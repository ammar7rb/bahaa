<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class VendorLegacyAccessTest extends TestCase
{
    public function test_financial_features_and_legacy_account_deletion_are_gone(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());
        foreach ([
            'api/v2/seller/account-delete', 'api/v3/seller/account-delete',
            'api/v3/seller/balance/transfer', 'api/v3/seller/insurance/pay',
            'api/v3/seller/insurance/offline-payment', 'vendor/balance/transfer',
            'vendor/insurance/pay', 'vendor/insurance/offline-payment',
        ] as $uri) {
            $route = $routes->first(fn ($route) => $route->uri() === $uri);
            $this->assertNotNull($route, $uri);
            try {
                $route->bind(\Illuminate\Http\Request::create('/'.$uri, $route->methods()[0]))->run();
                $this->fail('A retired route was executable: '.$uri);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
                $this->assertSame(410, $error->getStatusCode(), $uri);
            }
        }
    }

    public function test_legacy_vendor_mutations_are_closed_and_current_workflows_remain_routed(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());

        $deprecated = $routes->filter(fn ($route) => preg_match(
            '#^api/(?:v2/seller/(?:messages|shipping|shipping-method)|v3/seller/(?:shipping|shipping-method))/#',
            $route->uri()
        ));
        $this->assertNotEmpty($deprecated);
        foreach ($deprecated as $route) {
            $this->assertContains('vendor_hidden_feature', $route->gatherMiddleware(), $route->uri());
        }

        $this->assertFalse($routes->contains(fn ($route) => $route->uri() === 'api/v2/seller/seller-update'));
        $legacyProfile = $routes->filter(fn ($route) => $route->uri() === 'vendor/profile/update/{id}');
        $this->assertCount(1, $legacyProfile);
        $this->assertSame(['GET', 'HEAD'], $legacyProfile->first()->methods());

        foreach (['account', 'account/password', 'inbox/support', 'orders/{order}/shipping-support',
            'orders/{order}/shipping-proofs', 'close-withdraw-request'] as $endpoint) {
            $route = $routes->first(fn ($route) => $route->uri() === 'api/v3/seller/'.$endpoint);
            $this->assertNotNull($route, $endpoint);
            $this->assertContains('seller_api_auth', $route->gatherMiddleware());
            $this->assertNotContains('vendor_hidden_feature', $route->gatherMiddleware());
        }
    }
}

