<?php

namespace Tests\Unit;

use App\Http\Middleware\RejectDuplicatePaymentProof;
use App\Services\PaymentProofFingerprintService;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DuplicatePaymentProofGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payment_proof.duplicate_guard' => true]);
        Storage::fake('local');
    }

    private function submit(string $bytes, Closure $handler): int
    {
        $request = Request::create('/api/v1/customer/order/place-by-offline-payment', 'POST', [], [],
            ['payment_proof' => UploadedFile::fake()->createWithContent('receipt.png', $bytes)],
            ['HTTP_ACCEPT' => 'application/json']);
        try {
            return app(RejectDuplicatePaymentProof::class)->handle($request, function ($request) use ($handler) {
                $guard = app(PaymentProofFingerprintService::class);
                $guard->stage($request, $request->file('payment_proof'));
                return $handler($request, $guard);
            })->getStatusCode();
        } catch (HttpResponseException $error) {
            return $error->getResponse()->getStatusCode();
        }
    }

    private function accept(Request $request, PaymentProofFingerprintService $guard)
    {
        $guard->accept($request);
        return response()->json([], 200);
    }

    private function image(int $size = 40): string
    {
        return UploadedFile::fake()->image('receipt.png', $size, $size)->get();
    }

    public function test_same_receipt_is_rejected_after_an_accepted_submission(): void
    {
        $bytes = $this->image();
        $this->assertSame(200, $this->submit($bytes, $this->accept(...)));
        $this->assertSame(422, $this->submit($bytes, $this->accept(...)));
        $this->assertSame(200, $this->submit($this->image(41), $this->accept(...)));
    }

    public function test_failed_submissions_do_not_reserve_receipts_even_with_http_200(): void
    {
        $bytes = $this->image();
        $this->assertSame(422, $this->submit($bytes, fn () => response()->json([], 422)));
        $this->assertSame(200, $this->submit($bytes, fn () => response()->json(['message' => 'address_not_found'])));
        $this->assertSame(200, $this->submit($bytes, $this->accept(...)));
    }

    public function test_overlapping_submissions_cannot_both_retain_the_same_receipt(): void
    {
        $bytes = $this->image();
        $this->assertSame(200, $this->submit($bytes, function ($request, $guard) use ($bytes) {
            $this->assertSame(409, $this->submit($bytes, $this->accept(...)));
            return $this->accept($request, $guard);
        }));
        $this->assertSame(422, $this->submit($bytes, $this->accept(...)));
    }

    public function test_a_rolled_back_payment_does_not_publish_the_fingerprint(): void
    {
        $bytes = $this->image();
        $this->assertSame(422, $this->submit($bytes, function ($request, $guard) {
            DB::beginTransaction();
            $guard->accept($request);
            DB::rollBack();
            return response()->json([], 422);
        }));
        $this->assertSame(200, $this->submit($bytes, $this->accept(...)));
    }
}
