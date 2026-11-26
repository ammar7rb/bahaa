<?php

namespace Tests\Unit;

use Tests\TestCase;

/** Review file "مراجعه1": buy-now sign-up, no vendor visibility option, admin printing. */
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

    // The vendor has no show/hide option at all (owner's decision).

    public function test_the_vendor_has_no_visibility_option(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('vendor.products.status-update'));
        foreach (app('router')->getRoutes() as $route) {
            $this->assertStringNotContainsString('seller\\ProductController@status_update', $route->getActionName());
        }
        foreach (['list', 'stock-limit-list', 'view'] as $view) {
            $this->assertStringNotContainsString('status-update', $this->source("resources/views/vendor-views/product/{$view}.blade.php"));
        }
    }

    // A product with one picture must be publishable and show it on its page.

    public function test_a_single_picture_also_becomes_the_gallery(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        $disk->put('product/thumbnail/one.webp', 'image');
        $service = app(\App\Services\ProductService::class);

        $this->assertSame([['image_name' => 'one.webp', 'storage' => 'public']], $service->galleryOrMainImage([], 'one.webp', 'public'));
        $disk->assertExists('product/one.webp');
        $kept = [['image_name' => 'two.webp', 'storage' => 'public']];
        $this->assertSame($kept, $service->galleryOrMainImage($kept, 'one.webp', 'public'));
        $this->assertSame([], $service->galleryOrMainImage([], 'missing.webp', 'public'));
        $this->assertSame([], $service->galleryOrMainImage([], null, 'public'));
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
