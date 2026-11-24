<?php

namespace App\Support;

/** Turns a raw settings audit row (JSON before/after) into short Arabic lines for the admin. */
class SettingsAuditPresenter
{
    public const KINDS = ['tax' => 'الضريبة', 'commission' => 'نسبة الشركة', 'package' => 'الباقات', 'shipping' => 'الشحن',
        'payment_destination' => 'جهات الدفع', 'legal_content' => 'المحتوى القانوني', 'advertising_placement' => 'الإعلانات',
        'catalog' => 'الكتالوج', 'company_product' => 'منتجات الشركة', 'account_security' => 'أمان الحسابات'];

    private const SUBJECTS = ['vendor_extra_ad_settings' => 'سعر الإعلان الإضافي', 'vendor_password_reset' => 'كلمة مرور تاجر',
        'customer_password_reset' => 'كلمة مرور عميل', 'seller' => 'تاجر', 'customer' => 'عميل', 'user' => 'عميل', 'group' => 'مجموعة',
        'rate_group' => 'مجموعة', 'global' => 'الإعداد العام', 'vendor_package' => 'باقة تاجر', 'customer_package' => 'باقة عميل',
        'monthly_package' => 'باقة شهرية', 'shipping_zone' => 'منطقة شحن', 'offline_payment_method' => 'جهة استلام', 'legal' => 'نص قانوني'];

    private const FIELDS = ['rate' => 'النسبة', 'commission_rate' => 'النسبة', 'enabled' => 'التفعيل', 'status' => 'الحالة',
        'unit_price' => 'السعر', 'price' => 'السعر', 'package_price' => 'سعر الباقة', 'max_slots' => 'أقصى عدد', 'name' => 'الاسم',
        'title' => 'العنوان', 'amount' => 'المبلغ', 'fixed_amount' => 'المبلغ الثابت', 'percentage' => 'النسبة', 'mode' => 'طريقة الحساب',
        'product_limit' => 'عدد المنتجات', 'coupon_limit' => 'عدد الكوبونات', 'package_validity_days' => 'مدة الباقة',
        'is_published' => 'النشر', 'report_price' => 'سعر التقرير', 'sort_order' => 'الترتيب', 'description' => 'الوصف',
        'method_name' => 'اسم الوسيلة', 'cost' => 'التكلفة', 'auth_token_rotated' => 'تسجيل الخروج من الأجهزة', 'content' => 'النص'];

    private const HIDDEN = ['id', 'created_at', 'updated_at', 'updated_by', 'created_by', 'revision', 'slug', 'images', 'image', 'thumbnail',
        'specifications', 'admin_id', 'deleted_at'];

    public static function kind(?string $kind): string
    {
        return self::KINDS[$kind] ?? 'إعداد';
    }

    public static function subject(object $entry): string
    {
        $type = (string) $entry->subject_type;
        $label = self::SUBJECTS[$type] ?? (str_contains($type, ':') ? self::model($type) : 'سجل');
        return $label.($entry->subject_id ? ' #'.$entry->subject_id : '');
    }

    /** @return list<string> one line per changed value: "الحقل: قبل ← بعد". */
    public static function changes(object $entry): array
    {
        $before = self::decode($entry->before);
        $after = self::decode($entry->after);
        $lines = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            if (!is_string($key) || in_array($key, self::HIDDEN, true)) continue;
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;
            if ($before && $old == $new) continue;
            $label = self::FIELDS[$key] ?? null;
            if (!$label) continue;
            $lines[] = $label.': '.($before ? self::value($old).' ← ' : '').self::value($new);
            if (count($lines) >= 6) break;
        }
        if (!$lines) $lines[] = $before ? 'تم التعديل' : 'تمت الإضافة';
        return $lines;
    }

    private static function model(string $type): string
    {
        [$model, $action] = array_pad(explode(':', $type, 2), 2, '');
        $name = ['Brand' => 'علامة تجارية', 'CompanyMedicalDevice' => 'جهاز طبي', 'Category' => 'قسم', 'Product' => 'منتج'][$model] ?? 'سجل';
        return $name.(['created' => ' (إضافة)', 'updated' => ' (تعديل)', 'deleted' => ' (حذف)'][$action] ?? '');
    }

    private static function decode(mixed $value): array
    {
        if (is_array($value)) return $value;
        if (is_object($value)) return (array) $value;
        $decoded = json_decode((string) $value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function value(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? 'مفعّل' : 'متوقف',
            is_array($value) => count($value).' عنصر',
            in_array((string) $value, ['fixed', 'percentage'], true) => ['fixed' => 'مبلغ ثابت', 'percentage' => 'نسبة'][(string) $value],
            default => mb_strimwidth((string) $value, 0, 60, '…'),
        };
    }
}
