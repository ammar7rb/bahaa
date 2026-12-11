<?php

namespace App\Http\Middleware;

use App\Models\GuestUser;
use Closure;
use Illuminate\Http\Request;

class APIGuestMiddleware
{
    /**
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next, ?string $mode = null): mixed
    {
        $customer = $request->bearerToken() ? auth('api')->user() : null;

        if ($mode === 'owned' && !$customer) {
            $guestId = GuestUser::verifiedId($request->input('guest_id'), $request->header('X-Guest-Token'));
            if ($guestId === null) {
                return response()->json(['errors' => [[
                    'code' => 'guest_session_required',
                    'message' => 'A verified guest session is required.',
                ]]], 403);
            }

            $request->merge(['guest_id' => $guestId, 'user' => null]);
            return $next($request);
        }
        if ($request->header('Authorization') || $request->guest_id) {
            if ($customer?->account_deleted_at) {
                return response()->json(['errors'=>[['code'=>'account_frozen','message'=>translate('the_account_is_suspended')]]],403);
            }
            // A suspended customer only reaches the support chat (none of these routes).
            if (RestrictSuspendedAccounts::customerIsSuspended($customer)) {
                return response()->json(['errors'=>[['code'=>'account_suspended','message'=>RestrictSuspendedAccounts::CUSTOMER_MESSAGE]],
                    'message'=>RestrictSuspendedAccounts::CUSTOMER_MESSAGE,'account_suspended'=>true],403);
            }
            $request->merge(['user' => $customer]);
            return $next($request);
        }

        return response()->json(['Unauthorized', 401]);
    }
}
