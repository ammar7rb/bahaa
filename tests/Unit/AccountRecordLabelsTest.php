<?php

namespace Tests\Unit;

use App\Services\AdministrativeReferenceService;
use App\Support\AccountRecordLabels;
use PHPUnit\Framework\TestCase;

class AccountRecordLabelsTest extends TestCase
{
    public function test_codes_read_as_arabic(): void
    {
        $this->assertSame('شحن المحفظة', AccountRecordLabels::detail('add_fund'));
        $this->assertSame('شراء باقة', AccountRecordLabels::detail('purchase'));
        $this->assertSame('ملغي', AccountRecordLabels::detail('canceled'));
        $this->assertSame('العميل لغى الطلب وهو مستني الباقة', AccountRecordLabels::detail('customer_canceled_waiting_for_package'));
        $this->assertSame('سبب مكتوب بالعربي', AccountRecordLabels::detail('سبب مكتوب بالعربي'));
    }

    public function test_references_are_short_and_readable(): void
    {
        $this->assertSame('تفعيل باقة #26', AccountRecordLabels::reference('customer-package-activation-26'));
        $this->assertSame('شحن ADC21', AccountRecordLabels::reference('customer-offline-deposit-21'));
        $this->assertSame('تحويل شحن ADC50', AccountRecordLabels::reference('deposit-transfer-50:a9d86194-df88-4702-ae1e-a47e7abe20f8'));
        $this->assertSame('طلب #100076', AccountRecordLabels::reference('100076', 'order'));
        $this->assertSame('دفع طلب', AccountRecordLabels::reference('order payment'));
    }

    public function test_account_identifiers_use_the_full_format_and_parse_back(): void
    {
        $this->assertSame('C000050', AdministrativeReferenceService::format('customer', 50));
        $this->assertSame('M000087', AdministrativeReferenceService::format('vendor', 87));
        $this->assertSame(['type' => 'sellers', 'id' => 87], AdministrativeReferenceService::parse('M000087'));
        $this->assertSame(['type' => 'users', 'id' => 50], AdministrativeReferenceService::parse('#c000050'));
    }
}
