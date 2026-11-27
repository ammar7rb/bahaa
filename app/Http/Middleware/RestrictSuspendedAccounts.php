<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Suspended accounts (owner's rule, 2026-11-27):
 * - A customer keeps browsing the store (home, products, categories, search, pages) but cannot
 *   act: no cart, checkout, wishlist, reviews or account changes. Opening the cart, checkout or
 *   the account pages shows the "account suspended" page; any other action is refused with the
 *   message. Support chat and notifications stay open.
 * - A vendor only reaches the support chat and notifications, as before.
 */
class RestrictSuspendedAccounts
{
    public const CUSTOMER_ROUTES = [
        'customer.suspended', 'customer.auth.logout',
        'account-tickets', 'customer.messages.index', 'support-ticket.*', 'ticket-submit',
        'customer.communication.index', 'customer.notifications.index', 'customer.notifications.show','customer.support.report',
        'contact.*', 'contacts', 'account-photos.show', 'change-language', 'currency.change',
    ];

    public const VENDOR_ROUTES = [
        'vendor.suspended', 'vendor.auth.logout', 'vendor.auth.login',
        'vendor.support', 'vendor.messages', 'vendor.messages.*', 'vendor.notifications', 'vendor.inbox.*',
    ];

    /** Vendor app requests a suspended vendor can still make. */
    public const VENDOR_API_PATHS = [
        'api/v3/seller/inbox', 'api/v3/seller/inbox/*', 'api/v3/seller/seller-info',
        'api/v3/seller/cm-firebase-token', 'api/v3/seller/language-change',
    ];

    /** Customer app requests a suspended customer can still make. */
    public const CUSTOMER_API_PATHS = [
        'api/v1/customer/info', 'api/v1/customer/support-ticket', 'api/v1/customer/support-ticket/*',
        'api/v1/customer/communication', 'api/v1/customer/support/reports', 'api/v1/notifications', 'api/v1/notifications/*',
        'api/v1/customer/cm-firebase-token', 'api/v1/auth/logout', 'api/v1/customer/account-status',
    ];

    public const CUSTOMER_MESSAGE = 'حسابك موقوف مؤقتًا من الإدارة، فمش هتقدر تشتري أو تعمل أي إجراء لحد ما يرجع. تقدر تتصفح المنتجات وتراسل الإدارة من «الدعم الفني».';

    /** Store pages a suspended customer may still open to browse (they need no account). */
    private const CUSTOMER_BLOCKED_PAGES = ['shop-cart', 'checkout-*', 'checkout', 'cart.*', 'wishlists', 'product-compare.*'];

    /** Store POSTs that only read (variant price, filters, header cart), so browsing keeps working. */
    private const CUSTOMER_READ_ONLY_POSTS = ['cart/variant_price', 'cart/nav-cart-items', 'cart/floating-nav-cart-items',
        'ajax-filter-products', 'products-view-style', 'flash-deals/*', 'vendor-shop/*'];

    /** Customer app catalog requests (no account needed) a suspended customer can still make. */
    private const CUSTOMER_API_BLOCKED_GET = ['api/v1/cart', 'api/v1/cart/*', 'api/v1/customer/*', 'api/v1/order/*', 'api/v1/coupon/*', 'api/v1/coupon*'];
    public const VENDOR_MESSAGE = 'حسابك موقوف مؤقتًا من الإدارة. تقدر تراسل الإدارة من «الدعم الفني» لحد ما الحساب يرجع.';

    public static function customerIsSuspended(?object $customer): bool
    {
        return $customer && !$customer->is_active && !$customer->account_deleted_at;
    }

    public static function vendorIsSuspended(?object $vendor): bool
    {
        return $vendor && $vendor->status === 'suspended';
    }

    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->is('admin*')) return $next($request);

        // Customer app: a suspended customer's token only reaches the support chat.
        if ($request->is('api/*')) {
            if ($request->is('api/v1/*') && !$request->is('api/v1/auth/*') && $request->bearerToken()
                && self::customerIsSuspended(auth('api')->user()) && !$request->is(...self::CUSTOMER_API_PATHS)
                && !$this->customerApiBrowsing($request)) {
                return response()->json([
                    'errors' => [['code' => 'account_suspended', 'message' => self::CUSTOMER_MESSAGE]],
                    'message' => self::CUSTOMER_MESSAGE, 'account_suspended' => true,
                ], 403);
            }
            return $next($request);
        }

        if ($request->is('vendor*', 'seller*')) {
            if (self::vendorIsSuspended(auth('seller')->user()) && !$request->routeIs(...self::VENDOR_ROUTES)) {
                return $this->refuse($request, 'vendor.suspended', self::VENDOR_MESSAGE);
            }
            return $next($request);
        }

        if (self::customerIsSuspended(auth('customer')->user()) && !$request->routeIs(...self::CUSTOMER_ROUTES)) {
            if ($this->customerBrowsing($request)) return $next($request);
            // A form or button on a store page: stay on the page and say why.
            if (!$request->isMethod('GET') && !$request->expectsJson() && !$request->ajax()) {
                \Brian2694\Toastr\Facades\Toastr::error(self::CUSTOMER_MESSAGE);
                return redirect()->back(fallback: route('home'))->with('account_suspended_message', self::CUSTOMER_MESSAGE);
            }
            return $this->refuse($request, 'customer.suspended', self::CUSTOMER_MESSAGE);
        }
        return $next($request);
    }

    /** A plain store page: GET, open to visitors (no customer-only middleware) and not cart or checkout. */
    private function customerBrowsing(Request $request): bool
    {
        if ($request->isMethod('POST') && $request->is(...self::CUSTOMER_READ_ONLY_POSTS)) return true;
        if (!$request->isMethod('GET') && !$request->isMethod('HEAD')) return false;
        $route = $request->route();
        if (!$route || $request->routeIs(...self::CUSTOMER_BLOCKED_PAGES)) return false;
        return !in_array('customer', $route->gatherMiddleware(), true);
    }

    /** App catalog requests: GET and not account, cart, order or coupon endpoints. */
    private function customerApiBrowsing(Request $request): bool
    {
        return $request->isMethod('GET') && !$request->is(...self::CUSTOMER_API_BLOCKED_GET);
    }

    private function refuse(Request $request, string $page, string $message): mixed
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['code' => 'account_suspended', 'message' => $message,
                'errors' => [['code' => 'account_suspended', 'message' => $message]],
                'redirect_url' => route($page)], 403);
        }
        return redirect()->route($page);
    }
}
