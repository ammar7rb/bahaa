<?php

namespace Tests\Unit;

use App\Support\PaymentFieldLabels;
use App\Support\SettingsAuditPresenter;
use PHPUnit\Framework\TestCase;

/** Settings pages show plain Arabic, never stored keys or raw JSON. */
class SettingsPlainTextTest extends TestCase
{
    public function test_payment_field_keys_have_arabic_names(): void
    {
        $this->assertSame('رقم المحفظة', PaymentFieldLabels::label('wallet_number'));
        $this->assertSame('رقم المحفظة أو الموبايل المحوّل منه', PaymentFieldLabels::label('sender_wallet_or_phone'));
        $this->assertSame('الاسم', PaymentFieldLabels::label('account_holder_full_name'));
        $this->assertDoesNotMatchRegularExpression('/_/', PaymentFieldLabels::label('payment_screenshot'));
    }

    public function test_audit_rows_read_as_short_arabic_changes(): void
    {
        $entry = (object) ['kind' => 'package', 'subject_type' => 'vendor_extra_ad_settings', 'subject_id' => 1,
            'before' => json_encode(['unit_price' => '100.00', 'enabled' => 1, 'updated_at' => '2026-01-01']),
            'after' => json_encode(['unit_price' => '150', 'enabled' => 1, 'max_slots' => 5])];
        $this->assertSame('الباقات', SettingsAuditPresenter::kind('package'));
        $this->assertSame('سعر الإعلان الإضافي #1', SettingsAuditPresenter::subject($entry));
        $changes = SettingsAuditPresenter::changes($entry);
        $this->assertContains('السعر: 100.00 ← 150', $changes);
        $this->assertContains('أقصى عدد: — ← 5', $changes);
        foreach ($changes as $line) $this->assertStringNotContainsString('updated_at', $line);

        $model = (object) ['kind' => 'catalog', 'subject_type' => 'Brand:created', 'subject_id' => 3, 'before' => null, 'after' => '{"name":"X","slug":"x"}'];
        $this->assertSame('علامة تجارية (إضافة) #3', SettingsAuditPresenter::subject($model));
        $this->assertSame(['الاسم: X'], SettingsAuditPresenter::changes($model));
    }
}
