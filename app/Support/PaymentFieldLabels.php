<?php

namespace App\Support;

/** Plain Arabic names for the stored keys of offline payment method fields. */
class PaymentFieldLabels
{
    /** Receiving details the administration can show to the payer. */
    public const RECEIVING = [
        'wallet_number' => 'رقم المحفظة',
        'instapay_address' => 'عنوان InstaPay',
        'account_holder_name' => 'اسم صاحب الحساب',
        'account_number' => 'رقم الحساب',
        'bank_name' => 'اسم البنك',
        'phone_number' => 'رقم الموبايل',
    ];

    /** What the payer types after transferring. The keys are read by the apps, so they never change. */
    public const PAYER = [
        'sender_name' => 'اسم المحوّل',
        'sender_wallet_or_phone' => 'رقم المحفظة أو الموبايل المحوّل منه',
        'sender_identifier' => 'رقم أو عنوان المحوّل',
        'payment_screenshot' => 'صورة إيصال التحويل',
        'transfer_reference' => 'رقم عملية التحويل',
    ];

    public static function label(?string $key): string
    {
        $key = (string) $key;
        return self::RECEIVING[$key] ?? self::PAYER[$key] ?? match (true) {
            str_contains($key, 'holder') || str_contains($key, 'name') => 'الاسم',
            str_contains($key, 'phone') || str_contains($key, 'wallet') || str_contains($key, 'number') => 'الرقم',
            str_contains($key, 'instapay') => 'عنوان InstaPay',
            str_contains($key, 'screenshot') || str_contains($key, 'receipt') => 'صورة الإيصال',
            default => trim(str_replace('_', ' ', $key)),
        };
    }
}
