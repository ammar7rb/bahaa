<?php

namespace App\Rules;

use App\Services\AccountIdentityService;
use App\Services\EgyptPhoneService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The phone is not used by another vendor or by any customer. */
class UniqueSellerPhone implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreSellerId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!app(EgyptPhoneService::class)->isValid($value)) return;
        $identity = app(AccountIdentityService::class);
        if ($identity->unchanged(AccountIdentityService::VENDOR, $this->ignoreSellerId, 'phone', $value)) return;
        $owner = $identity->phoneOwner($value, AccountIdentityService::VENDOR, $this->ignoreSellerId);
        if ($owner) $fail($identity->phoneMessage($owner, AccountIdentityService::VENDOR));
    }
}
