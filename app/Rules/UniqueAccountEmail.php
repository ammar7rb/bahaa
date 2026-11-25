<?php

namespace App\Rules;

use App\Services\AccountIdentityService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The email is not used by any other customer or vendor account. */
class UniqueAccountEmail implements ValidationRule
{
    public function __construct(private readonly string $kind, private readonly ?int $ignoreId = null) {}

    public static function customer(?int $ignoreId = null): self { return new self(AccountIdentityService::CUSTOMER, $ignoreId); }
    public static function vendor(?int $ignoreId = null): self { return new self(AccountIdentityService::VENDOR, $ignoreId); }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || trim($value) === '') return;
        $identity = app(AccountIdentityService::class);
        if ($identity->unchanged($this->kind, $this->ignoreId, 'email', $value)) return;
        $owner = $identity->emailOwner($value, $this->kind, $this->ignoreId);
        if ($owner) $fail($identity->emailMessage($owner, $this->kind));
    }
}
