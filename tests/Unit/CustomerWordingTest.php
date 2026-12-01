<?php

namespace Tests\Unit;

use Tests\TestCase;

class CustomerWordingTest extends TestCase
{
    public function test_customer_labels_resolve_for_english_and_both_arabic_locale_codes(): void
    {
        $expected = [
            'en' => ['Wallet balance', 'Credit limit renewal', 'Product tax', 'Administration is reviewing the refund.'],
            'ar' => ['رصيد المحفظة', 'تجديد الحد الائتماني', 'ضريبة المنتجات', 'طلب رد المبلغ قيد مراجعة الإدارة.'],
            'sa' => ['رصيد المحفظة', 'تجديد الحد الائتماني', 'ضريبة المنتجات', 'طلب رد المبلغ قيد مراجعة الإدارة.'],
        ];
        $keys = ['customer.wallet_balance', 'customer.wallet_entry_renew_limit', 'customer.product_tax', 'refund_waiting'];

        foreach ($expected as $locale => $strings) {
            app()->setLocale($locale);
            $this->assertSame($strings, array_map('orderUiText', $keys));
        }
    }
}
