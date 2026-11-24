<?php

namespace App\Services;

use App\Models\Seller;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lets the administration find a customer or vendor account and set a new
 * password directly. The password is hashed only; it is never logged,
 * audited or shown again. Every existing login of the account is ended.
 */
class AdminAccountPasswordService
{
    public const TYPES = ['customer', 'vendor'];

    public function search(string $type, string $term): Collection
    {
        $term = trim($term);
        if ($term === '' || !in_array($type, self::TYPES, true)) {
            return collect();
        }
        $phones = app(EgyptPhoneService::class);
        $isId = ctype_digit($term) && strlen($term) <= 9;
        $isPhone = $phones->isValid($term);
        $isEmail = filter_var($term, FILTER_VALIDATE_EMAIL) !== false;

        $query = $type === 'vendor' ? Seller::query()->with('shop:id,seller_id,name') : User::query()->where('id', '!=', 0);
        $query->where(function ($q) use ($term, $isId, $isPhone, $isEmail, $phones, $type) {
            if ($isId) $q->orWhere('id', (int) $term);
            if ($isPhone) $q->orWhereIn('phone', $phones->aliases($term));
            if ($isEmail) $q->orWhere('email', $term);
            // Partial phone, e-mail or name only when the term is not an exact identifier.
            if (!$isId && !$isEmail && !$isPhone && mb_strlen($term) >= 3) {
                $like = '%' . addcslashes($term, '%_\\') . '%';
                $q->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)
                    ->orWhere('f_name', 'like', $like)->orWhere('l_name', 'like', $like);
                if ($type === 'vendor') $q->orWhereHas('shop', fn ($s) => $s->where('name', 'like', $like));
            }
        });

        return $query->orderByDesc('id')->limit(10)->get();
    }

    public function reset(string $type, int $accountId, string $password, int $adminId, bool $mustChange = false): void
    {
        abort_unless(in_array($type, self::TYPES, true) && $adminId > 0, 422);
        if (strlen($password) < 8 || strlen($password) > 72) {
            throw ValidationException::withMessages(['password' => 'كلمة السر لازم تكون من 8 لـ 72 حرف.']);
        }

        DB::transaction(function () use ($type, $accountId, $password, $adminId, $mustChange) {
            if ($type === 'vendor') {
                $seller = Seller::query()->lockForUpdate()->findOrFail($accountId);
                $seller->password = Hash::make($password);
                $seller->remember_token = Str::random(60);
                // Ends every app login: the API compares the bearer token with this hash.
                if (Schema::hasColumn('sellers', 'auth_token')) $seller->auth_token = hash('sha256', Str::random(80));
                $seller->save();
                Log::info('admin_set_vendor_password', ['seller_id' => $seller->id, 'admin_id' => $adminId]);
                return;
            }

            $user = User::query()->lockForUpdate()->findOrFail($accountId);
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
                'must_change_password' => $mustChange,
                'temporary_password_expires_at' => $mustChange ? now()->addHours(24) : null,
                'password_revision' => (int) $user->password_revision + 1,
            ])->save();
            if (Schema::hasTable('oauth_access_tokens')) {
                $ids = DB::table('oauth_access_tokens')->where('user_id', $user->id)->pluck('id');
                DB::table('oauth_access_tokens')->whereIn('id', $ids)->update(['revoked' => true]);
                if (Schema::hasTable('oauth_refresh_tokens')) DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $ids)->update(['revoked' => true]);
            }
            // Open recovery requests for this account are answered by this change.
            if (Schema::hasTable('customer_password_recovery_requests')) {
                DB::table('customer_password_recovery_requests')->where('customer_id', $user->id)
                    ->whereIn('status', ['pending', 'verified', 'issued'])
                    ->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now(),
                        'verification_note' => DB::raw("COALESCE(verification_note, 'غيّرت الإدارة كلمة السر مباشرة.')")]);
            }
            app(CustomerProfileAuditService::class)->record($user->id, 'profile', $user->id, 'admin_password_set', ['password' => ['changed' => true]]);
        }, 3);
    }
}
