<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CustomerWalletWithdrawalService
{
    public function feePercent(): float
    {
        return max(0, min(100, (float) (BusinessSetting::where('type', 'customer_withdrawal_fee_percent')->value('value') ?? 10)));
    }

    public function days(): int
    {
        // Days from the administration's approval until the net amount is paid (1 to 30, 3 by default).
        return max(1, min(30, (int) (BusinessSetting::where('type', 'customer_withdrawal_days')->value('value') ?? 3)));
    }

    public function request(int $customerId, float $amount, float $expectedFee, string $key, ?int $payoutMethodId = null): object
    {
        if (!is_finite($amount) || $amount <= 0) {
            $this->invalid('أدخل مبلغًا صحيحًا للسحب.');
        }

        $methods = app(CustomerPayoutMethodService::class);
        $method = $methods->available() ? $methods->approvedFor($customerId, (int) $payoutMethodId) : null;

        return DB::transaction(function () use ($customerId, $amount, $expectedFee, $key, $method) {
            $customer = User::lockForUpdate()->findOrFail($customerId);
            $existing = DB::table('customer_wallet_withdrawals')->where('customer_id', $customerId)->where('request_key', $key)->first();
            $amount = round($amount, 3);
            if ($existing) {
                if (abs((float) $existing->amount - $amount) > 0.0001 || abs((float) $existing->fee_percent - $expectedFee) > 0.0001) {
                    $this->invalid('مرجع الطلب مستخدم لعملية أخرى.');
                }
                return $existing;
            }
            $feePercent = $this->feePercent();
            if (abs($feePercent - $expectedFee) > 0.0001) {
                $this->invalid('تغيرت نسبة الرسوم. حدّث الصفحة وراجع الصافي قبل التأكيد.');
            }
            if (!$customer->is_active || $customer->account_deleted_at || $amount > round((float) $customer->wallet_balance, 3)) {
                $this->invalid('الحساب غير متاح للسحب أو الرصيد غير كافٍ.');
            }
            if ($amount > round(max(0, (float) $customer->wallet_balance - $this->lockedCancellationCredit($customerId)), 3)) {
                $this->invalid('جزء من الرصيد الناتج عن إلغاء الطلب غير متاح للسحب قبل تاريخه المحدد.');
            }
            $fee = round($amount * $feePercent / 100, 3);
            $net = round($amount - $fee, 3);
            if ($net <= 0) {
                $this->invalid('صافي السحب يجب أن يكون أكبر من صفر.');
            }
            $id = DB::table('customer_wallet_withdrawals')->insertGetId([
                'customer_id' => $customerId, 'request_key' => $key, 'amount' => $amount,
                'fee_percent' => $feePercent, 'fee_amount' => $fee, 'net_amount' => $net,
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ] + ($method ? ['payout_method_id' => $method->id, 'payout_details' => json_encode(['type' => $method->type, 'label' => $method->label()] + $method->details, JSON_UNESCAPED_UNICODE)] : []));
            $customer->wallet_balance = round((float) $customer->wallet_balance - $amount, 3);
            $customer->save();
            $this->ledger($customer, $id, $amount, false);
            return DB::table('customer_wallet_withdrawals')->find($id);
        }, 3);
    }

    /** Allocate purchase debits to refunds in receipt order, without treating withdrawal holds as purchases. */
    public function lockedCancellationCredit(int $customerId): float
    {
        if (!Schema::hasTable('order_cancellation_settlements')) return 0.0;
        $grants = DB::table('order_cancellation_settlements')->where('customer_id', $customerId)
            ->where('canceled_by', 'customer')->orderBy('created_at')->orderBy('id')->get();
        $balances = [];
        foreach ($grants as $grant) {
            $receipt = WalletTransaction::query()->where('user_id', $customerId)
                ->where('reference', $grant->financial_reference)->where('credit', '>', 0)->orderBy('id')->value('id');
            $balances[] = ['receipt' => $receipt, 'amount' => max(0, (float) $grant->refund_amount), 'unlock' => $grant->credit_expires_at];
        }
        if (!$balances) return 0.0;
        $debits = WalletTransaction::query()->where('user_id', $customerId)->where('debit', '>', 0)
            ->whereNotIn('transaction_type', ['withdrawal_hold', 'cancellation_credit_expiry'])->orderBy('id')->get(['id', 'debit']);
        foreach ($debits as $debit) {
            $remaining = (float) $debit->debit;
            foreach ($balances as &$grant) {
                if ($remaining <= 0) break;
                if (!$grant['receipt'] || $grant['receipt'] >= $debit->id) continue;
                $used = min($remaining, $grant['amount']);
                $grant['amount'] -= $used;
                $remaining -= $used;
            }
            unset($grant);
        }
        return round(array_sum(array_map(fn ($grant) => $grant['unlock'] && now()->lt(\Illuminate\Support\Carbon::parse($grant['unlock'])) ? $grant['amount'] : 0, $balances)), 3);
    }

    public function review(int $id, int $adminId, string $decision, ?string $note, ?string $reference): object
    {
        return DB::transaction(function () use ($id, $adminId, $decision, $note, $reference) {
            $initial = DB::table('customer_wallet_withdrawals')->find($id);
            abort_unless($initial, 404);
            $customer = User::lockForUpdate()->findOrFail($initial->customer_id);
            $row = DB::table('customer_wallet_withdrawals')->where('id', $id)->lockForUpdate()->first();
            if ($decision === 'approve' && $row->status === 'pending') {
                $updates = ['status' => 'approved', 'approved_at' => now(), 'due_at' => now()->addDays($this->days())];
            } elseif ($decision === 'reject' && in_array($row->status, ['pending', 'approved'], true)) {
                if (!trim((string) $note)) {
                    $this->invalid('اكتب سبب الرفض.');
                }
                $customer->wallet_balance = round((float) $customer->wallet_balance + (float) $row->amount, 3);
                $customer->save();
                $this->ledger($customer, $id, (float) $row->amount, true);
                $updates = ['status' => 'rejected'];
            } elseif ($decision === 'complete' && $row->status === 'approved') {
                if (!trim((string) $reference)) {
                    $this->invalid('سجّل مرجع التحويل بعد الصرف الفعلي للعميل.');
                }
                if (now()->lt(\Illuminate\Support\Carbon::parse($row->due_at))) {
                    $this->invalid('موعد الصرف المعتمد لم يحِن بعد.');
                }
                if (DB::table('customer_wallet_withdrawals')->where('reference', trim($reference))->where('id', '!=', $id)->exists()) {
                    $this->invalid('مرجع الصرف مسجل بالفعل.');
                }
                $updates = ['status' => 'completed', 'completed_at' => now(), 'reference' => trim($reference)];
            } else {
                $this->invalid('حالة طلب السحب تغيرت. حدّث الصفحة.');
            }
            DB::table('customer_wallet_withdrawals')->where('id', $id)->update($updates + [
                'admin_id' => $adminId, 'admin_note' => $note, 'updated_at' => now(),
            ]);
            app(CustomerPaymentNotificationService::class)->notify($customer->id,
                'wallet-withdrawal-'.$id.'-'.$updates['status'],
                match ($updates['status']) {
                    'approved' => 'تم اعتماد طلب السحب #'.$id.'. هيتحوّل لك '.formatOrderMoney($row->net_amount).' يوم '.$updates['due_at']->format('Y-m-d')
                        .(($p = json_decode((string) ($row->payout_details ?? ''), true)) ? ' على '.($p['label'] ?? '').' '.($p['phone'] ?? $p['address'] ?? $p['account_number'] ?? '') : '').'.',
                    'rejected' => 'تم رفض طلب السحب #'.$id.' وإعادة المبلغ كاملًا للمحفظة. '.$note,
                    default => 'تم تسجيل صرف طلب السحب #'.$id.'. مرجع العملية '.$reference,
                });
            return DB::table('customer_wallet_withdrawals')->find($id);
        }, 3);
    }

    private function ledger(User $customer, int $id, float $amount, bool $credit): void
    {
        WalletTransaction::create([
            'user_id' => $customer->id, 'transaction_id' => (string) \Illuminate\Support\Str::uuid(),
            'reference' => 'customer-withdrawal-'.$id.($credit ? '-return' : '-hold'),
            'transaction_type' => $credit ? 'withdrawal_return' : 'withdrawal_hold', 'payment_method' => 'purchase_wallet',
            'credit' => $credit ? $amount : 0, 'debit' => $credit ? 0 : $amount,
            'admin_bonus' => 0, 'balance' => $customer->wallet_balance,
        ]);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['withdrawal' => $message]);
    }
}
