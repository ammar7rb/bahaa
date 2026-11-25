<?php

namespace App\Rules;

use App\Services\AccountIdentityService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The phone is not used by another customer or by any vendor. */
class UniqueCustomerPhone implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreCustomerId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!app(\App\Services\EgyptPhoneService::class)->isValid($value)) return;
        $identity = app(AccountIdentityService::class);
        if ($identity->unchanged(AccountIdentityService::CUSTOMER, $this->ignoreCustomerId, 'phone', $value)) return;
        $owner = $identity->phoneOwner($value, AccountIdentityService::CUSTOMER, $this->ignoreCustomerId);
        if ($owner) $fail($identity->phoneMessage($owner, AccountIdentityService::CUSTOMER));
    }
}
