<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * A suspended customer or vendor can still sign in on the website, but can
 * only talk to the administration (support chat and notifications) until the
 * account is reactivated. Every other page leads to the "account suspended"
 * page; other requests are refused.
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

    public const CUSTOMER_MESSAGE = 'حسابك موقوف مؤقتًا من الإدارة. تقدر تراسل الإدارة من «الدعم الفني» لحد ما الحساب يرجع.';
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
                && self::customerIsSuspended(auth('api')->user()) && !$request->is(...self::CUSTOMER_API_PATHS)) {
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
            return $this->refuse($request, 'customer.suspended', self::CUSTOMER_MESSAGE);
        }
        return $next($request);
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
