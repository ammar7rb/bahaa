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

    private function submit(string $bytes, Closure $handler, string $name = 'IMG-20261126-0001.png'): int
    {
        $request = Request::create('/api/v1/customer/order/place-by-offline-payment', 'POST', [], [],
            ['payment_proof' => UploadedFile::fake()->createWithContent($name, $bytes)],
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

    // Owner's rule (2026-11-28): a receipt uploaded before is never refused, by name or by picture.
    public function test_a_receipt_uploaded_before_is_accepted_again(): void
    {
        $bytes = $this->image();
        $this->assertSame(200, $this->submit($bytes, $this->accept(...), 'Transfer-88.png'));
        $this->assertSame(200, $this->submit($bytes, $this->accept(...), 'Transfer-88.png'), 'same name and same picture');
        $this->assertSame(200, $this->submit($this->image(41), $this->accept(...), 'transfer-88.PNG'));
    }

    public function test_the_handler_decides_the_response(): void
    {
        $this->assertSame(422, $this->submit($this->image(), fn () => response()->json([], 422)));
        $this->assertSame(200, $this->submit($this->image(), $this->accept(...)));
    }
}
