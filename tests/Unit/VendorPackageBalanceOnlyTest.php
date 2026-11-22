<?php

namespace Tests\Unit;

use Tests\TestCase;

class VendorPackageBalanceOnlyTest extends TestCase
{
    public function test_package_dialog_offers_payments_balance_only(): void
    {
        $dialog = file_get_contents(resource_path('views/vendor-views/package/partials/payment-dialog.blade.php'));
        $this->assertStringNotContainsString('instapay', strtolower($dialog));
        $this->assertStringNotContainsString('vendor.packages.offline-payment', $dialog);
        $this->assertStringContainsString("route('vendor.packages.pay')", $dialog);
        $this->assertStringContainsString("route('vendor.balance.payments')", $dialog);
    }

    public function test_package_transfer_submission_is_refused(): void
    {
        $service = file_get_contents(app_path('Services/VendorPackageOfflinePaymentService.php'));
        $this->assertMatchesRegularExpression('/abort_unless\([^;]+;\s*\/\/[^\n]*\n\s*throw ValidationException::withMessages/', $service);
    }

    public function test_order_alert_preview_shows_only_number_and_total(): void
    {
        $preview = file_get_contents(resource_path('views/layouts/vendor/partials/v2/_inbox-previews.blade.php'));
        $this->assertStringContainsString('لديك طلب رقم', $preview);
        $orderBranch = substr($preview, strpos($preview, "=== 'order_alert')\n"), 600);
        $this->assertStringNotContainsString("\$preview['body']", explode('@else', $orderBranch)[0]);
        $this->assertStringNotContainsString('items_count', explode('@else', $orderBranch)[0]);
    }
}
