<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class APIGuestMiddleware
{
    /**
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->header('Authorization') && app('auth')->guard('api')) {
            if (auth('api')->user() && auth('api')->user()->account_deleted_at) {
                return response()->json(['errors'=>[['code'=>'account_frozen','message'=>translate('the_account_is_suspended')]]],403);
            }
            // A suspended customer only reaches the support chat (none of these routes).
            if (RestrictSuspendedAccounts::customerIsSuspended(auth('api')->user())) {
                return response()->json(['errors'=>[['code'=>'account_suspended','message'=>RestrictSuspendedAccounts::CUSTOMER_MESSAGE]],
                    'message'=>RestrictSuspendedAccounts::CUSTOMER_MESSAGE,'account_suspended'=>true],403);
            }
            $request->merge(['user' => auth('api')->user()]);
            return $next($request);
        } elseif ($request->guest_id) {
            return $next($request);
        }

        return response()->json(['Unauthorized', 401]);
    }
}
