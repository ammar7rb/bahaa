<?php

namespace App\Http\Middleware;

use App\Services\PaymentProofFingerprintService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RejectDuplicatePaymentProof
{
    public function __construct(private readonly PaymentProofFingerprintService $fingerprints) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!config('payment_proof.duplicate_guard', !app()->runningUnitTests())
            || !in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)
            || $request->is('admin/*', 'api/*/admin/*')) {
            return $next($request);
        }

        $this->fingerprints->open($request);
        try {
            return $next($request);
        } finally {
            $this->fingerprints->close($request);
        }
    }
}
