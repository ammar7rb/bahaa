<?php

namespace Tests\Unit;

use App\Support\ProductStock;
use Illuminate\Http\Request;
use Tests\TestCase;

/** Review file "مراجعه1", points 27–34: vendor products, vendor orders, admin customer list. */
class AccountReviewRound3Test extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(resource_path('views/'.$path));
    }

    // 27. Several images at once, and the main image is visible.

    public function test_product_images_are_picked_together_and_the_main_one_is_shown(): void
    {
        $images = $this->source('vendor-views/product/add/_additional-images.blade.php');
        $this->assertStringContainsString('data-vendor-main-slot', $images);
        $this->assertMatchesRegularExpression('/<input type="file" multiple[^>]*data-bulk-image-input/', $images);
        $this->assertStringContainsString('/6', $images);
        $script = file_get_contents(public_path('assets/back-end/js/vendor-product-entry.js'));
        $this->assertStringContainsString('bulkInput.click()', $script);
    }

    // 28. Stock is optional.

    public function test_an_empty_stock_publishes_as_available_and_reads_as_not_set(): void
    {
        foreach ([null, '', '  '] as $empty) {
            $request = Request::create('/', 'POST', ['current_stock' => $empty]);
            ProductStock::fill($request);
            $this->assertSame(ProductStock::UNCOUNTED, $request->input('current_stock'));
        }
        $request = Request::create('/', 'POST', ['current_stock' => '0']);
        ProductStock::fill($request);
        $this->assertSame('0', $request->input('current_stock'), 'a real zero stays zero');

        $this->assertSame('غير محدد', ProductStock::label(ProductStock::UNCOUNTED));
        $this->assertSame('12', ProductStock::label(12));
        $this->assertSame('', ProductStock::formValue(ProductStock::UNCOUNTED));
        $this->assertSame('12', ProductStock::formValue(12));

        $pricing = $this->source('vendor-views/product/add/_pricing-others.blade.php');
        $this->assertDoesNotMatchRegularExpression('/name="current_stock"[^>]*required/s', substr($pricing, strpos($pricing, 'name="current_stock"'), 300));
        $this->assertStringNotContainsString('اكتب الكمية المتاحة في المخزون', file_get_contents(public_path('assets/back-end/js/vendor/product-add-update.js')));
    }

    // 29–30. Field order and «أخرى».

    public function test_the_product_form_follows_the_owner_order(): void
    {
        $form = $this->source('vendor-views/product/add-new.blade.php');
        $basic = strpos($form, "add._basic-setup");
        $unit = strpos($form, "['specPart' => 'sale']");
        $price = strpos($form, 'add._pricing-others');
        $category = strpos($form, 'add._general-setup');
        $this->assertTrue($basic < $unit && $unit < $price && $price < $category);

        $edit = $this->source('vendor-views/product/edit.blade.php');
        $this->assertTrue(strpos($edit, "'specPart' => 'sale'") < strpos($edit, 'update._pricing-others')
            && strpos($edit, 'update._pricing-others') < strpos($edit, 'update._general-setup'));
    }

    public function test_category_and_brand_offer_other(): void
    {
        $add = $this->source('vendor-views/product/add/_general-setup.blade.php');
        $this->assertSame(2, substr_count($add, '<option value="other"'));
        $this->assertStringContainsString('data-other-field="brand_id"', $add);
        $edit = $this->source('vendor-views/product/update/_general-setup.blade.php');
        $this->assertSame(2, substr_count($edit, '<option value="other"'));
    }

    // 31 & 33. No internal explanations in what the vendor reads.

    public function test_vendor_order_messages_carry_no_internal_explanations(): void
    {
        $messages = (new \ReflectionClassConstant(\App\Http\Controllers\Vendor\VendorFulfillmentController::class, 'SUCCESS'))->getValue();
        $this->assertSame('تم رفض الطلب.', $messages['reject']);
        $this->assertSame('تم إلغاء الطلب.', $messages['cancel']);
        foreach ($messages as $text) {
            $this->assertStringNotContainsString('إبلاغ الإدارة', $text);
            $this->assertStringNotContainsString('غرامة', $text);
        }
        $this->assertStringNotContainsString('تفاصيل الطلب مخفية', $this->source('vendor-views/order/_order-cards.blade.php'));
    }

    // 32. Products, then decisions, then delivery stages.

    public function test_vendor_order_page_shows_products_then_decisions_then_stages(): void
    {
        $page = $this->source('vendor-views/order/fulfillment.blade.php');
        $products = strpos($page, 'vf-products');
        $decisions = strpos($page, "@include('vendor-views.order._fulfillment-portions')", (int) $products);
        $stages = strpos($page, '<div class="vf-progress"', (int) $products);
        $this->assertNotFalse($products);
        $this->assertTrue($products < $decisions && $decisions < $stages);
    }

    // 34. The customer table scrolls on its own.

    public function test_the_accounts_table_scrolls_inside_itself(): void
    {
        $css = file_get_contents(public_path('assets/back-end/css/customer-accounts.css'));
        $this->assertStringContainsString('.ca-table { max-height:calc(100vh - 220px); overflow:auto;', $css);
        $this->assertStringContainsString('.ca-table-accounts :is(th,td):last-child { position:sticky;', $css);
    }
}
