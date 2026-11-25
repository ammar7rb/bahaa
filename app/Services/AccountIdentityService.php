<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One phone number and one email belong to one account only: a customer
 * (users) or a vendor (sellers), never both.
 */
class AccountIdentityService
{
    public const CUSTOMER = 'customer';
    public const VENDOR = 'vendor';

    public function __construct(private readonly EgyptPhoneService $phones) {}

    /** Which kind of account already uses this phone: 'customer', 'vendor' or null. */
    public function phoneOwner(mixed $phone, ?string $ignoreKind = null, ?int $ignoreId = null): ?string
    {
        $local = $this->phones->normalizeLocal($phone);
        if ($local === '') return null;
        $aliases = $this->phones->aliases($local);

        if (Schema::hasTable('users')) {
            $customers = DB::table('users')->where(function ($q) use ($aliases, $local) {
                $q->whereIn('phone', $aliases);
                if (Schema::hasColumn('users', 'canonical_phone')) $q->orWhere('canonical_phone', $local);
            });
            if ($ignoreKind === self::CUSTOMER && $ignoreId) $customers->where('id', '!=', $ignoreId);
            if ($customers->exists()) return self::CUSTOMER;
        }

        if (Schema::hasTable('sellers')) {
            $vendors = DB::table('sellers')->whereIn('phone', $aliases);
            if ($ignoreKind === self::VENDOR && $ignoreId) $vendors->where('id', '!=', $ignoreId);
            if ($vendors->exists()) return self::VENDOR;
        }
        return null;
    }

    /** Which kind of account already uses this email: 'customer', 'vendor' or null. */
    public function emailOwner(mixed $email, ?string $ignoreKind = null, ?int $ignoreId = null): ?string
    {
        $email = strtolower(trim((string) $email));
        if ($email === '') return null;

        if (Schema::hasTable('users')) {
            $customers = DB::table('users')->whereRaw('LOWER(email) = ?', [$email]);
            if ($ignoreKind === self::CUSTOMER && $ignoreId) $customers->where('id', '!=', $ignoreId);
            if ($customers->exists()) return self::CUSTOMER;
        }

        if (Schema::hasTable('sellers')) {
            $vendors = DB::table('sellers')->whereRaw('LOWER(email) = ?', [$email]);
            if ($ignoreKind === self::VENDOR && $ignoreId) $vendors->where('id', '!=', $ignoreId);
            if ($vendors->exists()) return self::VENDOR;
        }
        return null;
    }

    /**
     * True when an account keeps the value it already has. Accounts that were
     * duplicated before this rule existed can still save their profile; only a
     * new or changed value is checked.
     */
    public function unchanged(string $kind, ?int $id, string $field, mixed $value): bool
    {
        $table = $kind === self::VENDOR ? 'sellers' : 'users';
        if (!$id || !Schema::hasTable($table)) return false;
        $current = DB::table($table)->where('id', $id)->value($field);
        if ($current === null) return false;
        if ($field === 'phone') {
            return $this->phones->normalizeLocal($current) === $this->phones->normalizeLocal($value);
        }
        return strtolower(trim((string) $current)) === strtolower(trim((string) $value));
    }

    public function phoneMessage(string $owner, string $forKind): string
    {
        if ($owner === $forKind) {
            return $forKind === self::CUSTOMER
                ? 'الرقم ده مسجل بالفعل. سجّل الدخول لحسابك.'
                : 'الرقم ده مسجل بالفعل لحساب تاجر.';
        }
        return $owner === self::VENDOR
            ? 'الرقم ده مسجل لحساب تاجر. كل رقم موبايل ينفع لحساب واحد بس، استخدم رقم تاني.'
            : 'الرقم ده مسجل لحساب عميل. كل رقم موبايل ينفع لحساب واحد بس، استخدم رقم تاني.';
    }

    public function emailMessage(string $owner, string $forKind): string
    {
        if ($owner === $forKind) return 'الإيميل ده مسجل بالفعل.';
        return $owner === self::VENDOR
            ? 'الإيميل ده مسجل لحساب تاجر. كل إيميل ينفع لحساب واحد بس، استخدم إيميل تاني.'
            : 'الإيميل ده مسجل لحساب عميل. كل إيميل ينفع لحساب واحد بس، استخدم إيميل تاني.';
    }
}
