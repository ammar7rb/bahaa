<?php

namespace App\Http\Middleware;

use Brian2694\Toastr\Facades\Toastr;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $customer = auth('customer')->user();
        // A suspended customer stays signed in; RestrictSuspendedAccounts limits
        // them to the support chat and notifications.
        if ($customer && !$customer->account_deleted_at
            && ($customer->is_active || \App\Http\Middleware\RestrictSuspendedAccounts::customerIsSuspended($customer))) {
            return $next($request);
        } elseif (Auth::guard('customer')->check()) {
            auth()->guard('customer')->logout();
            Toastr::warning(translate('the_account_is_suspended'));
        } else {
            Toastr::info(translate('login_first_for_next_steps'));
        }
        return redirect()->route('customer.auth.login');
    }
}
