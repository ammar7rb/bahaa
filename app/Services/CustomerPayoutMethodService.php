<?php

namespace App\Services;

use App\Models\CustomerPayoutMethod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Where a customer's withdrawals are paid: a mobile wallet number, an InstaPay
 * address or a bank account. The customer adds it, the administration approves
 * it, and only approved methods can receive a withdrawal.
 */
class CustomerPayoutMethodService
{
    public const MAX_PER_CUSTOMER = 5;

    public function available(): bool
    {
        return Schema::hasTable('customer_payout_methods');
    }

    public function forCustomer(int $customerId): Collection
    {
        return $this->available()
            ? CustomerPayoutMethod::query()->where('customer_id', $customerId)->where('status', '!=', 'removed')->latest('id')->get()
            : collect();
    }

    public function approvedFor(int $customerId, int $methodId): CustomerPayoutMethod
    {
        $method = $this->available() ? CustomerPayoutMethod::query()->where('customer_id', $customerId)->find($methodId) : null;
        if (!$method || $method->status !== 'approved') {
            throw ValidationException::withMessages(['payout_method_id' => 'اختار طريقة استلام اعتمدتها الإدارة.']);
        }
        return $method;
    }

    public function add(int $customerId, array $input): CustomerPayoutMethod
    {
        $type = (string) ($input['type'] ?? '');
        if (!array_key_exists($type, CustomerPayoutMethod::TYPES)) $this->invalid('type', 'اختار نوع طريقة الاستلام.');
        $holder = trim((string) ($input['holder_name'] ?? ''));
        if (mb_strlen($holder) < 3) $this->invalid('holder_name', 'اكتب اسم صاحب الحساب.');
        $details = ['holder_name' => mb_substr($holder, 0, 150)];
        $phones = app(EgyptPhoneService::class);
        if ($type === 'mobile_wallet') {
            if (!$phones->isValid($input['phone'] ?? '')) $this->invalid('phone', 'اكتب رقم موبايل مصري صحيح من 11 رقم.');
            $details['phone'] = $phones->normalizeLocal($input['phone']);
        } elseif ($type === 'instapay') {
            $address = trim((string) ($input['address'] ?? ''));
            if ($phones->isValid($address)) $address = $phones->normalizeLocal($address);
            elseif (!preg_match('/^[A-Za-z0-9._-]{3,60}@instapay$/i', $address)) $this->invalid('address', 'اكتب رقم الموبايل المربوط بـ InstaPay أو العنوان بالشكل name@instapay.');
            $details['address'] = $address;
        } else {
            $bank = trim((string) ($input['bank_name'] ?? ''));
            $account = preg_replace('/\s+/', '', (string) ($input['account_number'] ?? ''));
            $iban = strtoupper(preg_replace('/\s+/', '', (string) ($input['iban'] ?? '')));
            if (mb_strlen($bank) < 2) $this->invalid('bank_name', 'اكتب اسم البنك.');
            if (!preg_match('/^[0-9]{6,30}$/', $account)) $this->invalid('account_number', 'اكتب رقم الحساب أرقام بس.');
            if ($iban !== '' && !preg_match('/^EG[0-9]{27}$/', $iban)) $this->invalid('iban', 'رقم الـ IBAN المصري بيبدأ بـ EG وبعده 27 رقم.');
            $details += ['bank_name' => mb_substr($bank, 0, 120), 'account_number' => $account] + ($iban !== '' ? ['iban' => $iban] : []);
        }

        return DB::transaction(function () use ($customerId, $type, $details) {
            \App\Models\User::query()->lockForUpdate()->findOrFail($customerId);
            $active = CustomerPayoutMethod::query()->where('customer_id', $customerId)->whereIn('status', ['pending', 'approved']);
            if ((clone $active)->count() >= self::MAX_PER_CUSTOMER) $this->invalid('type', 'وصلت للحد الأقصى ('.self::MAX_PER_CUSTOMER.' طرق). امسح طريقة قديمة الأول.');
            if ((clone $active)->where('type', $type)->get()->contains(fn ($m) => $m->details == $details)) $this->invalid('type', 'الطريقة دي مضافة قبل كده.');
            return CustomerPayoutMethod::query()->create(['customer_id' => $customerId, 'type' => $type, 'details' => $details, 'status' => 'pending']);
        });
    }

    public function remove(int $customerId, int $methodId): void
    {
        $method = CustomerPayoutMethod::query()->where('customer_id', $customerId)->findOrFail($methodId);
        $method->update(['status' => 'removed']);
    }

    public function review(int $methodId, int $adminId, bool $approve, ?string $note): CustomerPayoutMethod
    {
        if ($adminId <= 0) abort(403);
        if (!$approve && !trim((string) $note)) $this->invalid('note', 'اكتب سبب الرفض عشان العميل يعرف يصلّح إيه.');
        return DB::transaction(function () use ($methodId, $adminId, $approve, $note) {
            $method = CustomerPayoutMethod::query()->lockForUpdate()->findOrFail($methodId);
            if ($method->status !== 'pending') $this->invalid('method', 'الطريقة دي اتراجعت قبل كده. حدّث الصفحة.');
            $method->update(['status' => $approve ? 'approved' : 'rejected', 'reviewed_by' => $adminId, 'reviewed_at' => now(), 'review_note' => $note ? trim($note) : null]);
            app(CustomerPaymentNotificationService::class)->notify($method->customer_id, 'payout-method-'.$method->id.'-'.$method->status,
                $approve ? 'اتعتمدت طريقة الاستلام ('.$method->summary().'). تقدر تطلب سحب عليها دلوقتي.'
                    : 'ماتعتمدتش طريقة الاستلام ('.$method->label().'). السبب: '.trim($note).'. ضيف طريقة صحيحة من صفحة السحب.');
            return $method;
        }, 3);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
