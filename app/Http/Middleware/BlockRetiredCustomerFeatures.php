<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Owner's decision (2026-11-29): loyalty points, refer & earn, coupons, product compare, the blog and the
 * public shops are removed from the website and the app. Their web pages send the customer to the home
 * page and their form posts answer 410, by path, so old links and bookmarks never open an empty page.
 * The app endpoints are closed in routes/rest_api/v1/api.php (RetiredFeatureController).
 */
class BlockRetiredCustomerFeatures
{
    private const RETIRED = [
        'loyalty', 'loyalty-exchange-currency', 'ajax-loyalty-currency-amount',
        'refer-earn',
        'user-coupons', 'coupon/apply', 'coupon/remove',
        'product-compare', 'product-compare/*', 'searched-products-for-compare',
        'blog', 'blog/*', 'popular-blog', 'app/blog', 'app/blog/*', 'app/popular-blog',
        'vendors', 'seller-profile/*', 'vendor-shop/*', 'search-shop', 'shop-follow', 'review-list-shop',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->is(...self::RETIRED)) {
            return $next($request);
        }
        if ($request->isMethod('GET') && !$request->expectsJson()) {
            return redirect()->route('home');
        }

        $message = 'الميزة دي اتشالت من المنصة.';
        return response()->json(['message' => $message, 'errors' => [['code' => 'retired', 'message' => $message]]], 410);
    }
}
