<?php

namespace App\Services;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PaymentProofFingerprintService
{
    public const DUPLICATE_MESSAGE = 'فيه صورة بنفس الاسم اترفعت قبل كده. أرفق صورة إيصال التحويل ده (أو غيّر اسم الملف).';

    /**
     * Names phones and browsers give every picture (an iPhone upload is always
     * "image.jpg"). Refusing them would block every later payment.
     */
    private const GENERIC_NAMES = ['image', 'photo', 'blob', 'file', 'receipt', 'screenshot', 'img', 'payment_screenshot'];
    private const CONTEXT = self::class;

    public function open(Request $request): void
    {
        $request->attributes->set(self::CONTEXT, ['locks' => [], 'pending' => []]);
    }

    /**
     * Owner's rule (2026-11-28): a receipt is never refused for being uploaded before (same name or
     * same picture); the administration reviews every transfer anyway. The check stays off.
     */
    public const ENABLED = false;

    /** Guard only an actual receipt selected by the payment handler. */
    public function stage(Request $request, ?UploadedFile $file): void
    {
        if (!self::ENABLED) return;
        $context = $request->attributes->get(self::CONTEXT);
        if ($context === null || !$file || !$file->isValid()) {
            return;
        }

        // The owner's rule: only a repeated file name is refused, never the picture itself.
        // getClientOriginalName() is already reduced to the base name by the upload layer.
        $name = mb_strtolower(trim($file->getClientOriginalName()));
        if ($name === '' || in_array(pathinfo($name, PATHINFO_FILENAME), self::GENERIC_NAMES, true)) {
            return;
        }
        $hash = hash('sha256', $name);
        if (isset($context['pending'][$hash])) {
            return;
        }

        $disk = Storage::disk('local');
        $stripe = substr($hash, 0, 2);
        if (!isset($context['locks'][$stripe])) {
            $directory = $disk->path('payment-proof-names/.locks');
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('Cannot create payment receipt lock directory.');
            }
            $lock = @fopen($directory.'/'.$stripe.'.lock', 'c');
            if ($lock === false) {
                throw new RuntimeException('Cannot open payment receipt lock.');
            }
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);
                $this->reject($request, 'يتم الآن التحقق من إيصال الدفع. أعد المحاولة بعد لحظات.', 409);
            }
            $context['locks'][$stripe] = $lock;
            $request->attributes->set(self::CONTEXT, $context);
        }

        $path = 'payment-proof-names/'.$stripe.'/'.$hash.'.json';
        if ($disk->exists($path)) {
            $this->reject($request, self::DUPLICATE_MESSAGE, 422);
        }

        // Check the receipt directory and reserve a temporary file before the
        // payment changes. Only a committed payment publishes a fingerprint.
        $directory = dirname($disk->path($path));
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create payment fingerprint directory.');
        }
        $temporary = tempnam($directory, '.receipt-');
        if ($temporary === false || realpath(dirname($temporary)) !== realpath($directory)) {
            if ($temporary !== false) {
                @unlink($temporary);
            }
            throw new RuntimeException('Cannot reserve a payment fingerprint file.');
        }
        $context['pending'][$hash] = ['temporary' => $temporary, 'path' => $disk->path($path)];
        $request->attributes->set(self::CONTEXT, $context);
        $marker = json_encode(['accepted_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR);
        if (file_put_contents($temporary, $marker) !== strlen($marker)) {
            throw new RuntimeException('Cannot write the payment fingerprint.');
        }
    }

    /** Call once a handler has retained the receipt in its payment record. */
    public function accept(Request $request): void
    {
        $pending = $request->attributes->get(self::CONTEXT)['pending'] ?? [];
        if ($pending === []) {
            return;
        }
        DB::afterCommit(function () use ($pending) {
            foreach ($pending as ['temporary' => $temporary, 'path' => $path]) {
                if (!is_file($path) && !rename($temporary, $path)) {
                    throw new RuntimeException('Cannot publish the accepted payment fingerprint.');
                }
            }
        });
    }

    public function close(Request $request): void
    {
        $context = $request->attributes->get(self::CONTEXT);
        foreach ($context['pending'] ?? [] as ['temporary' => $temporary]) {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
        foreach ($context['locks'] ?? [] as $lock) {
            fclose($lock);
        }
        $request->attributes->remove(self::CONTEXT);
    }

    private function reject(Request $request, string $message, int $status): never
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            throw new HttpResponseException(response()->json([
                'message' => $message,
                'errors' => ['payment_proof' => [$message]],
            ], $status));
        }

        if ($request->is('vendor/*')) {
            \Devrabiul\ToastMagic\Facades\ToastMagic::error($message);
        } else {
            \Brian2694\Toastr\Facades\Toastr::error($message);
        }
        throw new HttpResponseException(back()->withErrors(['payment_proof' => $message])
            ->withInput($request->except(array_keys($request->allFiles()))));
    }
}
