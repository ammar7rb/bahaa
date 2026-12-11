<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WalletCheckoutHttpTest extends TestCase
{
    public function test_wallet_checkout_is_a_post_inside_the_web_group_with_a_rate_limit(): void
    {
        $route = Route::getRoutes()->getByName('checkout-complete-wallet');
        $this->assertNotNull($route);
        $this->assertContains('POST', $route->methods());
        $this->assertNotContains('GET', $route->methods());
        $middleware = $route->gatherMiddleware();
        $this->assertContains('web', $middleware);
        $this->assertContains('throttle:10,1', $middleware);
    }
}
