<?php

namespace App\Services;

use App\Models\OfflinePaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** One bounded, backwards-compatible transfer field format for vendor payments. */
class VendorOfflinePaymentInputService
{
    public function reference(Request $request, array $information, bool $required = false): ?string
    {
        $reference = $request->input('transfer_reference');
        foreach (['transfer_reference','transaction_reference','transaction_id','reference_number','reference'] as $key) {
            if ($reference !== null) break;
            $reference = $information[$key] ?? null;
        }
        if (!$required && ($reference === null || (is_string($reference) && trim($reference) === ''))) return null;
        if (!is_scalar($reference) || trim((string)$reference) === '' || mb_strlen((string)$reference) > 191) {
            throw ValidationException::withMessages(['transfer_reference'=>'رقم عملية التحويل مطلوب، بحد أقصى ١٩١ حرفًا.']);
        }
        return trim((string)$reference);
    }
    public function information(Request $request, OfflinePaymentMethod $method, bool $requireReference = false): array
    {
        $information = $request->input('method_information');
        if ($information === null) {
            $json = $request->input('method_informations', '{}');
            if (is_array($json)) {
                $information = $json;
            } else {
                if ($json === null || $json === '') $json = '{}';
                if (!is_string($json) || strlen($json) > 10000) $this->invalid();
                $information = json_decode($json, true);
            }
        }
        if (!is_array($information) || count($information) > 30) $this->invalid();
        foreach ($information as $key => $value) {
            if (!is_string($key) || mb_strlen($key) > 100 || !is_scalar($value) || mb_strlen((string) $value) > 1000) $this->invalid();
        }
        $canonical = $request->input('transfer_reference', $information['transfer_reference'] ?? null);
        foreach ($method->method_informations ?? [] as $field) {
            $key = $field['customer_input'] ?? null;
            if (!$requireReference && in_array($key,['transfer_reference','transaction_reference','transaction_id','reference_number','reference'],true)) continue;
            if (in_array($key,['transfer_reference','transaction_reference','transaction_id','reference_number','reference'],true)
                && is_scalar($canonical) && trim((string)$canonical) !== '' && mb_strlen((string)$canonical) <= 191) $information[$key] = trim((string)$canonical);
            if ($key && $key !== 'payment_screenshot' && ($field['is_required'] ?? false)
                && (!array_key_exists($key, $information) || trim((string) $information[$key]) === '')) {
                throw ValidationException::withMessages(['method_information' => 'أكمل بيانات التحويل المطلوبة: '.$key]);
            }
            if ($key && str_contains($key, 'phone') && isset($information[$key]) && trim((string) $information[$key]) !== '') {
                $information[$key] = $this->phone((string) $information[$key]);
            }
        }
        return $information;
    }

    /** A sender phone/wallet number: an Egyptian mobile number of exactly 11 digits (Arabic digits accepted). */
    private function phone(string $value): string
    {
        $digits = preg_replace('/[\s\-]+/u', '', strtr(trim($value), ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']));
        if (str_starts_with($digits, '+20')) $digits = '0'.substr($digits, 3);
        elseif (str_starts_with($digits, '0020')) $digits = '0'.substr($digits, 4);
        if (!preg_match('/^01\d{9}$/', $digits)) {
            throw ValidationException::withMessages(['method_information' => 'رقم المحفظة أو الموبايل لازم يكون 11 رقم ويبدأ بـ 01.']);
        }
        return $digits;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['method_information' => 'بيانات التحويل غير صحيحة.']);
    }
}
