<?php

namespace Tests\Unit;

use App\Http\Middleware\StripVendorFromCustomerApiMiddleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tests\TestCase;

class CustomerHidesVendorTest extends TestCase
{
    public function test_customer_api_answers_never_contain_vendor_or_product_code(): void
    {
        $middleware = new StripVendorFromCustomerApiMiddleware();
        $payload = ['products' => [[
            'id' => 7, 'name' => 'Device', 'slug' => 'device', 'unit_price' => 500, 'code' => 'MWSGLXKLPKBI', 'public_code' => 'P7',
            'seller' => ['id' => 3, 'shop' => ['name' => 'Shop']], 'shop' => ['name' => 'Shop'], 'colors' => [['name' => 'Red', 'code' => '#f00']],
        ]], 'shop_name' => 'Shop'];
        $response = $middleware->handle(Request::create('/api/v1/products'), fn () => new JsonResponse($payload));
        $json = json_encode($response->getData(true));

        $this->assertStringNotContainsString('Shop', $json);
        $this->assertStringNotContainsString('MWSGLXKLPKBI', $json);
        $this->assertStringNotContainsString('"seller"', $json);
        $this->assertStringContainsString('#f00', $json, 'colour codes are not product codes');
        $this->assertStringContainsString('"unit_price":500', $json);
    }

    public function test_product_page_templates_do_not_print_vendor_or_code(): void
    {
        $page = file_get_contents(base_path('resources/themes/theme_sigma_care/theme-views/product/details.blade.php'));
        $this->assertStringNotContainsString("\$product->seller->shop->name", $page);
        $this->assertStringNotContainsString("\$product->code", $page);
        $meta = file_get_contents(base_path('resources/themes/theme_aster/theme-views/partials/_productSEOMetaContentData.blade.php'));
        $this->assertStringNotContainsString('shop->name', $meta);
    }
}
