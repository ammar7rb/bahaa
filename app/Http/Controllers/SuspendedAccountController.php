<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RestrictSuspendedAccounts;

/** The page a suspended customer or vendor sees: only the support chat is open. */
class SuspendedAccountController extends Controller
{
    public function customer()
    {
        if (!RestrictSuspendedAccounts::customerIsSuspended(auth('customer')->user())) {
            return redirect()->route('home');
        }
        return response()->view('account-suspended', [
            'audience' => 'customer',
            'supportUrl' => route('account-tickets'),
            'logoutUrl' => route('customer.auth.logout'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function vendor()
    {
        if (!RestrictSuspendedAccounts::vendorIsSuspended(auth('seller')->user())) {
            return redirect()->route('vendor.dashboard.index');
        }
        return response()->view('account-suspended', [
            'audience' => 'vendor',
            'supportUrl' => route('vendor.support'),
            'logoutUrl' => route('vendor.auth.logout'),
        ])->header('Cache-Control', 'private, no-store');
    }
}
