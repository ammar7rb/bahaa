<?php

namespace App\Http\Middleware;

use App\Models\Seller;
use App\Services\SellerRegistrationVerificationService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SellerApiAuthMiddleware
{
    public function __construct(
        private readonly SellerRegistrationVerificationService $verificationService,
    ) {
    }

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure(Request): (Response|RedirectResponse) $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $token = explode(' ', $request->header('authorization'));
        if (count($token) > 1 && strlen($token[1]) > 30) {
            $seller = Seller::where(['auth_token' => hash('sha256', $token['1'])])->first();
            if (isset($seller)) {
                // A suspended vendor stays signed in to the app, but only the support
                // chat (and the basics the app loads to show it) answer.
                if (RestrictSuspendedAccounts::vendorIsSuspended($seller)) {
                    if (!$request->is(...RestrictSuspendedAccounts::VENDOR_API_PATHS)) {
                        return response()->json([
                            'errors' => [['code' => 'account_suspended', 'message' => RestrictSuspendedAccounts::VENDOR_MESSAGE]],
                            'message' => RestrictSuspendedAccounts::VENDOR_MESSAGE, 'account_suspended' => true,
                        ], 403);
                    }
                    $request['seller'] = $seller;
                    return $next($request);
                }
                if (!in_array($seller->status, ['approved', 'pending'], true)) {
                    return response()->json([
                        'errors' => [[
                            'code' => 'seller_account_not_approved',
                            'message' => translate('please_wait_for_admin_approval'),
                        ]],
                        'eligibility' => $this->verificationService->getEligibility($seller),
                    ], 403);
                }

                if ($this->verificationService->requiresPhoneVerification($seller)) {
                    return response()->json([
                        'errors' => [[
                            'code' => 'seller_phone_verification_required',
                            'message' => translate('Please_verify_your_phone'),
                        ]],
                        'registration_reference' => $seller->registration_reference,
                        'eligibility' => $this->verificationService->getEligibility($seller),
                    ], 403);
                }

                $request['seller'] = $seller;
                return app(\App\Http\Middleware\VendorOrderBoundary::class)->handle($request,
                    fn ($request) => app(\App\Http\Middleware\VendorProductWorkspaceBoundary::class)->handle($request, $next, (int) $seller->id), (int) $seller->id);
            }
        }

        return response()->json([
            'auth-001' => translate('Your existing session token does not authorize you any more')
        ], 401);
    }
}
