<?php

namespace Tests\Unit;

use App\Http\Controllers\RestAPI\v1\RetiredFeatureController;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Owner's decision (2026-11-29): loyalty, refer & earn, coupons, compare and public shops are removed. */
class RetiredFeatureApiTest extends TestCase
{
    private const RETIRED = [
        'GET api/v1/customer/loyalty/list', 'POST api/v1/customer/loyalty/loyalty-exchange-currency',
        'POST api/v1/cart/get-referral-discount-redeem',
        'GET api/v1/coupon/apply', 'GET api/v1/coupon/list', 'GET api/v1/coupon/applicable-list', 'GET api/v1/coupons/{slug}/seller-wise-coupons',
        'GET api/v1/customer/compare/list', 'POST api/v1/customer/compare/product-store',
        'DELETE api/v1/customer/compare/clear-all', 'GET api/v1/customer/compare/product-replace',
        'GET api/v1/seller', 'GET api/v1/seller/list/{type}', 'GET api/v1/seller/more',
        'GET api/v1/seller/{slug}/products',
    ];

    public function test_every_removed_feature_endpoint_answers_gone(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->mapWithKeys(fn ($route) => [collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first().' '.$route->uri() => $route]);
        foreach (self::RETIRED as $key) {
            $this->assertTrue($routes->has($key), $key.' is still routed');
            $this->assertSame(RetiredFeatureController::class, ltrim(Str::before($routes[$key]->getActionName(), '@'), chr(92)), $key);
        }
        $response = app(RetiredFeatureController::class)();
        $this->assertSame(410, $response->getStatusCode());
        $this->assertSame('retired', $response->getData(true)['errors'][0]['code']);
    }
}
