<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Customer transfer data; never changes vendor payment method configuration. */
class CustomerTransferInformationService
{
    /**
     * The sender's number is required; the sender's name is optional and never
     * blocks a payment (the owner's decision). A name is kept as typed.
     */
    public function sender(array $data, bool $requireName = false): array
    {
        $phone = app(EgyptPhoneService::class);
        $number = $data['sender_phone'] ?? $data['sender_identifier'] ?? '';
        $name = $data['sender_name'] ?? '';
        if (!is_string($number) || !is_string($name)) {
            throw ValidationException::withMessages(['sender_name' => 'أدخل رقم المرسل واسم الحساب بشكل صحيح.']);
        }
        $name = trim($name);
        if (!$phone->isValid($number)) {
            throw ValidationException::withMessages(['sender_phone' => 'أدخل رقم موبايل مصري من 11 رقمًا يبدأ بـ 010 أو 011 أو 012 أو 015']);
        }
        if ($requireName && $name === '') {
            throw ValidationException::withMessages(['sender_name' => 'أدخل اسم المحوّل كما يظهر في التحويل.']);
        }
        $name = mb_substr(strip_tags($name), 0, 150);
        return ['sender_phone' => $phone->normalizeLocal($number)] + ($name !== '' ? ['sender_name' => $name] : []);
    }

    public function recipientIsNumber(array $field): bool
    {
        $label = (string) ($field['input_name'] ?? '');
        if (preg_match('/name|owner|holder|اسم|صاحب/iu', $label)) return false;
        return (bool) preg_match('/number|phone|mobile|account|wallet|instapay|address|رقم|محفظ|حساب|عنوان/iu', $label);
    }
}
