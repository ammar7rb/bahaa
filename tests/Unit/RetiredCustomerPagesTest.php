<?php

namespace Tests\Unit;

use App\Http\Middleware\BlockRetiredCustomerFeatures;
use Illuminate\Http\Request;
use Tests\TestCase;

/** Owner's decision (2026-11-29): the removed features' pages never open, and their forms are refused. */
class RetiredCustomerPagesTest extends TestCase
{
    private function visit(string $method, string $path, bool $json = false)
    {
        $request = Request::create($path, $method);
        if ($json) $request->headers->set('Accept', 'application/json');
        return (new BlockRetiredCustomerFeatures)->handle($request, fn () => response('page'));
    }

    public function test_removed_pages_go_home_and_their_posts_are_gone(): void
    {
        foreach (['/loyalty', '/refer-earn', '/user-coupons', '/product-compare/index', '/blog', '/blog/a-post', '/vendors', '/seller-profile/3', '/vendor-shop/x'] as $path) {
            $this->assertSame(route('home'), $this->visit('GET', $path)->getTargetUrl(), $path);
        }
        $this->assertSame(410, $this->visit('POST', '/coupon/apply')->getStatusCode());
        $this->assertSame(410, $this->visit('GET', '/loyalty', json: true)->getStatusCode());
    }

    public function test_other_pages_are_untouched(): void
    {
        foreach (['/', '/shop-cart', '/account-order', '/products', '/blogger-tips', '/vendor/dashboard'] as $path) {
            $this->assertSame('page', $this->visit('GET', $path)->getContent(), $path);
        }
    }
}
