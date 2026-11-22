<?php

namespace Tests\Unit;

use App\Http\Requests\Vendor\VendorAddRequest;
use Tests\TestCase;

class RegistrationTermsTest extends TestCase
{
    public function test_vendor_registration_requires_the_terms_checkbox(): void
    {
        $rules = (new VendorAddRequest())->rules();
        $this->assertSame('accepted', $rules['terms_accepted']);
    }

    public function test_both_forms_link_the_terms_page_with_a_required_checkbox(): void
    {
        foreach (['resources/views/customer-account/registration-fields.blade.php',
            'resources/themes/theme_sigma_care/theme-views/seller-views/auth/register.blade.php'] as $view) {
            $source = file_get_contents(base_path($view));
            $this->assertStringContainsString('name="terms_accepted"', $source, $view);
            $this->assertMatchesRegularExpression('/name="terms_accepted"[^>]*required/', $source, $view);
            $this->assertStringContainsString('/business-page/terms-and-conditions', $source, $view);
        }
    }

    public function test_registration_pages_do_not_mention_installments_or_packages(): void
    {
        foreach (['resources/views/customer-account/registration-fields.blade.php',
            'resources/themes/theme_aster/theme-views/seller-views/auth/partial/header.blade.php'] as $view) {
            $source = file_get_contents(base_path($view));
            $this->assertStringNotContainsString('تقسيط', $source, $view);
            $this->assertStringNotContainsString('باقات', $source, $view);
        }
    }
}
