<?php

namespace Tests\Unit;

use Tests\TestCase;

/** Review file "مراجعه1": buy-now sign-up, product visibility switch, admin printing. */
class AccountReviewRound4Test extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(base_path($path));
    }

    // 1. A visitor pressing «اشترِ الآن» gets the sign-up form, not the login window.

    public function test_guest_buy_now_opens_the_sign_up_form(): void
    {
        $js = $this->source('resources/themes/theme_sigma_care/public/assets/js/custom.js');
        $this->assertStringContainsString('window.sigmaOpenCheckoutRegister', $js);
        $this->assertStringContainsString('if (typeof onAdded === "function") onAdded();', $js);
        $this->assertStringContainsString('window.sigmaOpenCheckoutRegister = function', $this->source('resources/views/customer-checkout/entry.blade.php'));
        $this->assertStringContainsString("custom.js') }}?v=8", $this->source('resources/themes/theme_sigma_care/theme-views/layouts/main-script.blade.php'));
    }

    // 19. The vendor visibility switch sends and remembers "off".

    public function test_an_unchecked_switch_means_off_and_approval_respects_it(): void
    {
        $controller = $this->source('app/Http/Controllers/Vendor/Product/ProductController.php');
        $this->assertStringContainsString("\$request->merge(['status' => \$request->input('status', 0)]);", $controller);
        $this->assertStringContainsString('rememberVendorVisibility($product, $status === 1)', $controller);
        $this->assertStringContainsString('hiddenByVendor', $this->source('app/Services/SellerProductReviewService.php'));

        $state = new \App\Models\VendorProductWorkspace();
        $service = app(\App\Services\VendorProductWorkspaceService::class);
        $state->seller_content = ['name' => 'x'];
        $this->assertFalse($service->hiddenByVendor($state));
        $state->seller_content = ['name' => 'x', 'vendor_hidden' => true];
        $this->assertTrue($service->hiddenByVendor($state));
        $this->assertFalse($service->hiddenByVendor(null));
    }

    // 25. Every admin page can be printed, and every table on it.

    public function test_the_admin_panel_has_print_buttons(): void
    {
        $header = $this->source('resources/views/layouts/admin/partials/v2/_header.blade.php');
        $this->assertStringContainsString('window.baFullPagePrint()', $header);
        $js = $this->source('public/assets/back-end/js/full-page-print.js');
        $this->assertStringContainsString('طباعة الجدول', $js);
        $this->assertStringContainsString('printCompletePage(table)', $js);
        $this->assertStringContainsString('full-page-print.js', $this->source('resources/views/layouts/admin/app.blade.php'));
    }
}
