<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderAdminPurchaseRefund;
use App\Models\User;
use App\Support\Commerce\OrderCommerceState;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The administration cancels a customer's order and refunds it to the purchase
 * wallet: it chooses an administrative fee kept from the paid amount and when
 * the rest reaches the wallet. On that date the scheduled refund is credited
 * automatically (orders:release-customer-purchase-refunds); before it, the
 * administration may credit it now, or deposit it by hand instead.
 */
class AdminCheckoutCancellationService
{
    public const REASON = 'admin_canceled_order';

    public function defaultDays(): int
    {
        return max(0, min(60, (int) (\App\Models\BusinessSetting::query()->where('type', 'customer_purchase_refund_delay_days')->value('value')
            ?? config('order_commerce.customer_insurance.purchase_refund_delay_days', 7))));
    }

    /**
     * Schedules the refunds of already-canceled, paid parts. The fee (base currency) is shared
     * between parts in proportion to what each one cost. Returns the created refunds.
     *
     * @param Collection<int, Order> $parts
     * @return Collection<int, OrderAdminPurchaseRefund>
     */
    public function schedule(Collection $parts, float $fee, int $days, string $note, int $adminId): Collection
    {
        if ($adminId <= 0) throw new DomainException('تعذر تحديد المسؤول.');
        if ($days < 0 || $days > 60) throw new DomainException('مدة الرد لازم تكون من 0 لـ 60 يوم.');
        $fee = round(max(0, $fee), 3);
        $paid = $parts->mapWithKeys(fn (Order $part) => [$part->id => $this->paidAmount($part)])->filter(fn ($amount) => $amount > 0);
        $total = round($paid->sum(), 3);
        if ($total <= 0) throw new DomainException('مفيش مبلغ مدفوع في الطلب ده يترد.');
        if ($fee > $total) throw new DomainException('المصاريف الإدارية أكبر من المبلغ المدفوع.');

        $dueAt = now()->addDays($days);
        $hasFeeColumns = Schema::hasColumn('order_admin_purchase_refunds', 'fee_amount');
        $remainingFee = $fee;
        $lastId = $paid->keys()->last();
        $created = collect();
        foreach ($paid as $orderId => $amount) {
            $share = $orderId === $lastId ? $remainingFee : round($fee * $amount / $total, 3);
            $share = min($share, $amount);
            $remainingFee = round($remainingFee - $share, 3);
            $net = round($amount - $share, 3);
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if (OrderAdminPurchaseRefund::query()->where('order_id', $orderId)->exists()
                || DB::table('order_cancellation_settlements')->where('order_id', $orderId)->exists()) {
                throw new DomainException('الطلب #'.$orderId.' له رد مسجل قبل كده.');
            }
            app(OrderRefundBoundary::class)->assertAccountRefundAllowed($order);
            $order->forceFill(['commerce_flow_status' => $net > 0 ? OrderCommerceState::PURCHASE_REFUND_PENDING : OrderCommerceState::CANCELLED,
                'commerce_flow_status_updated_at' => now(), 'operational_blocked_by' => 'admin_cancellation', 'operational_block_reason' => self::REASON])->save();
            if ($net <= 0) continue;
            $refund = OrderAdminPurchaseRefund::query()->create([
                'order_id' => $orderId, 'customer_id' => $order->customer_id, 'amount' => $net, 'status' => 'scheduled',
                'due_at' => $dueAt, 'reason' => self::REASON, 'admin_id' => $adminId, 'refund_method' => 'purchase_wallet',
                'admin_note' => trim($note) !== '' ? trim($note) : null,
            ]);
            if ($hasFeeColumns) DB::table('order_admin_purchase_refunds')->where('id', $refund->id)->update(['gross_amount' => $amount, 'fee_amount' => $share]);
            app(OrderFinancialAuditService::class)->record($order, 'admin_cancellation_refund_scheduled', 'order_admin_purchase_refunds', (int) $refund->id,
                ['financial_before' => null, 'financial_after' => ['refund_status' => 'scheduled', 'gross' => $amount, 'fee' => $share, 'amount' => $net, 'due_at' => $dueAt->toIso8601String()]], $adminId);
            $created->push($refund);
        }
        return $created;
    }

    /** Credits a scheduled refund today instead of on its date. */
    public function releaseNow(int $refundId): void
    {
        $refund = OrderAdminPurchaseRefund::query()->findOrFail($refundId);
        if ($refund->status !== 'scheduled') throw new DomainException('الرد ده مش مستني ميعاده. حدّث الصفحة.');
        $refund->update(['due_at' => now()]);
        if (!app(AdminOrderGateService::class)->releaseScheduledRefund($refund->fresh())) {
            throw new DomainException('تعذر إضافة المبلغ دلوقتي؛ راجع حالة الطلب أو أي رد تاني مسجل عليه.');
        }
    }

    /**
     * The administration deposits the money by hand instead of the automatic credit:
     * the scheduled refund is closed and the deposited amount is credited once.
     */
    public function depositManually(int $refundId, float $amount, string $note, int $adminId): void
    {
        if ($amount <= 0) throw new DomainException('اكتب مبلغ أكبر من صفر.');
        DB::transaction(function () use ($refundId, $amount, $note, $adminId) {
            $refund = OrderAdminPurchaseRefund::query()->lockForUpdate()->findOrFail($refundId);
            if ($refund->status !== 'scheduled') throw new DomainException('الرد ده اتقفل قبل كده. حدّث الصفحة.');
            $order = Order::query()->lockForUpdate()->findOrFail($refund->order_id);
            User::query()->lockForUpdate()->findOrFail($refund->customer_id);
            $reference = 'admin-manual-refund-order-'.$refund->order_id;
            app(CustomerPurchaseWalletPolicyService::class)->creditPurchaseRefund((int) $refund->customer_id, $amount, $reference);
            $refund->update(['status' => 'completed', 'completed_at' => now(), 'reference' => $reference, 'refund_method' => 'manual_deposit',
                'amount' => round((float) currencyConverter($amount), 3), 'admin_id' => $adminId, 'admin_note' => trim($note) !== '' ? trim($note) : $refund->admin_note]);
            $order->forceFill(['commerce_flow_status' => OrderCommerceState::CANCELLED, 'commerce_flow_status_updated_at' => now(),
                'operational_blocked_by' => null, 'operational_block_reason' => 'purchase_refund_completed'])->save();
            app(OrderFinancialAuditService::class)->record($order->fresh(), 'admin_cancellation_refund_manual', 'order_admin_purchase_refunds', (int) $refund->id,
                ['financial_after' => ['refund_status' => 'completed', 'method' => 'manual_deposit', 'amount' => $amount, 'reference' => $reference]], $adminId);
            DB::afterCommit(fn () => app(CustomerCommunicationService::class)->recordRefund((int) $refund->customer_id, (int) $refund->order_id, 'manual-'.$refund->id, $amount, 'purchase_wallet'));
        }, 3);
    }

    public function notifyScheduled(Order $lead, Collection $refunds, float $fee): void
    {
        if ($lead->is_guest || !$lead->customer_id) return;
        $net = round($refunds->sum('amount'), 3);
        $message = $net > 0
            ? 'جارٍ معالجة إلغاء طلبك رقم '.$lead->id.'. هيتضاف '.formatOrderMoney($net).' لمحفظة مشترياتك يوم '.$refunds->max('due_at')->format('Y-m-d')
                .($fee > 0 ? ' بعد خصم مصاريف إدارية '.formatOrderMoney($fee) : '').'.'
            : 'تم إلغاء طلبك رقم '.$lead->id.'. المبلغ المدفوع اتخصم بالكامل كمصاريف إدارية.';
        app(CustomerPaymentNotificationService::class)->notify((int) $lead->customer_id, 'order-'.$lead->id.'-admin-cancel-scheduled', $message);
    }

    private function paidAmount(Order $order): float
    {
        if ($order->is_guest || !$order->customer_id || $order->payment_status !== 'paid') return 0.0;
        $amount = (float) ($order->init_order_amount ?: $order->order_amount);
        if ((float) $order->paid_amount > 0) $amount = min($amount, (float) $order->paid_amount);
        return round($amount, 3);
    }
}
