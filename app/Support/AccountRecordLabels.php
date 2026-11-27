<?php

namespace App\Support;

use App\Services\AdministrativeReferenceService;

/**
 * Readable Arabic wording for the codes stored in account ledgers
 * (transaction types, order statuses, refund reasons, references).
 * Display only: the stored values never change.
 */
class AccountRecordLabels
{
    private const DETAILS = [
        'add_fund' => 'شحن المحفظة', 'add_fund_by_admin' => 'إضافة رصيد من الإدارة', 'add_fund_by_customer' => 'شحن المحفظة',
        'purchase' => 'شراء باقة', 'renew_limit' => 'تجديد الحد الشرائي', 'activation' => 'تفعيل باقة',
        'renew_package' => 'تجديد الباقة', 'upgrade' => 'ترقية الباقة', 'downgrade' => 'تخفيض الباقة',
        'monthly_subscription' => 'باقة شهرية', 'subscription_payment' => 'باقة شهرية',
        'order_place' => 'دفع طلب', 'order_payment' => 'دفع طلب', 'order_refund' => 'رد مبلغ طلب', 'refund' => 'رد مبلغ',
        'loyalty_point' => 'نقاط ولاء', 'withdraw' => 'سحب', 'withdrawal' => 'سحب', 'debt_repayment' => 'سداد دين',
        'customer_canceled_waiting_for_package' => 'العميل لغى الطلب وهو مستني الباقة',
        'customer_canceled' => 'إلغاء من العميل', 'admin_canceled' => 'إلغاء من الإدارة', 'vendor_canceled' => 'إلغاء من التاجر',
        'purchase_wallet' => 'رصيد المشتريات', 'wallet_balance' => 'رصيد المحفظة', 'customer_wallet' => 'رصيد المحفظة',
        'pending' => 'قيد المراجعة', 'confirmed' => 'تم التأكيد', 'processing' => 'جاري التجهيز',
        'out_for_delivery' => 'جاري الشحن', 'delivered' => 'تم التسليم', 'canceled' => 'ملغي', 'cancelled' => 'ملغي',
        'returned' => 'مرتجع', 'failed' => 'تعذّر التسليم', 'paid' => 'مدفوع', 'unpaid' => 'غير مدفوع',
        'approved' => 'مقبول', 'rejected' => 'مرفوض', 'completed' => 'مكتمل', 'refunded' => 'تم الرد',
        'cash_on_delivery' => 'الدفع عند الاستلام', 'offline_payment' => 'تحويل يدوي', 'digital_payment' => 'دفع إلكتروني',
        'credit' => 'إضافة', 'debit' => 'خصم',
        'extra_ad_purchase' => 'شراء إعلان إضافي', 'additional_slot' => 'إعلان إضافي', 'operating_deposit' => 'شحن رصيد المدفوعات',
        'operating_deposit_reversal' => 'إلغاء شحن رصيد', 'penalty_refund' => 'رد غرامة', 'penalty_refund_reversal' => 'إلغاء رد غرامة',
        'sales_to_operating_transfer' => 'تحويل من المبيعات للمدفوعات', 'seller_delivered_sales' => 'مبيعات طلب اتسلّم',
        'seller_operating_refund_reserve' => 'حجز لرد مبلغ', 'seller_withdrawal_processed' => 'سحب اتصرف', 'seller_withdrawal_reserve' => 'حجز طلب سحب',
        'vendor_charge_collected' => 'تحصيل مديونية', 'cancellation_penalty' => 'غرامة إلغاء', 'package_purchase' => 'شراء باقة',
        'admin_debt' => 'مديونية من الإدارة', 'subscribe' => 'اشتراك', 'renew' => 'تجديد', 'change_package' => 'تغيير باقة',
    ];

    /** A free-text reason, or a stored code turned into words. */
    public static function detail(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') return '—';
        if (!preg_match('/^[a-z0-9_.\-]+$/i', $value)) return $value;
        $key = strtolower(str_replace(['-', ' '], '_', $value));
        if (isset(self::DETAILS[$key])) return self::DETAILS[$key];
        // Never call translate() here: it writes every unknown key into the language files.
        $known = trans('messages.'.$key);
        return is_string($known) && preg_match('/\p{Arabic}/u', $known) ? $known : 'حركة مسجلة';
    }

    /** Short reference people can read and search for. */
    public static function reference(?string $value, ?string $recordType = null): string
    {
        $value = trim((string) $value);
        if ($value === '') return '—';
        // Internal idempotency keys carry a random suffix after ":"; it means nothing to a person.
        $value = preg_replace('/[-:][0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', '', $value);
        $patterns = [
            '/^customer-package-activation-(\d+)$/' => fn ($m) => 'تفعيل باقة #'.$m[1],
            '/^customer-package-(?:renewal|renew)-(\d+)$/' => fn ($m) => 'تجديد باقة #'.$m[1],
            '/^customer-offline-deposit-(\d+)$/' => fn ($m) => 'شحن '.AdministrativeReferenceService::format('customer_balance_deposit', (int) $m[1]),
            '/^deposit-transfer-(\d+)$/' => fn ($m) => 'تحويل شحن '.AdministrativeReferenceService::format('customer_balance_deposit', (int) $m[1]),
            '/^seller-offline-deposit-(\d+)$/' => fn ($m) => 'شحن '.AdministrativeReferenceService::format('seller_balance_deposit', (int) $m[1]),
            '/^(?:order|order-refund|refund)-(\d+)$/' => fn ($m) => 'طلب #'.$m[1],
            '/^delivered-sales:(\d+)$/' => fn ($m) => 'مبيعات طلب #'.$m[1],
            '/^customer-admin-adjustment$/' => fn ($m) => 'تعديل رصيد من الإدارة',
            '/^admin-confirmed_payment$/' => fn ($m) => 'شحن أكدته الإدارة',
            '/^reassign-(\d+)-(\d+)$/' => fn ($m) => 'إعادة تعيين طلب #'.$m[1],
        ];
        foreach ($patterns as $pattern => $render) {
            if (preg_match($pattern, $value, $match)) return $render($match);
        }
        // Plain English words stored as a reference (e.g. "order payment") read as a label.
        if (preg_match('/^[a-z][a-z _]*$/i', $value)) return self::detail(str_replace(' ', '_', $value));
        if (ctype_digit($value) && in_array($recordType, ['order', 'refund_requests', 'order_admin_purchase_refunds'], true)) return 'طلب #'.$value;
        return $value;
    }
}
