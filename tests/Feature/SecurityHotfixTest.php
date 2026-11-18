<?php

namespace Tests\Feature;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Http\Controllers\RestAPI\v1\auth\CustomerAPIAuthController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SecurityHotfixTest extends TestCase
{
    public function test_admin_guard_uses_a_new_session_and_remember_cookie_namespace(): void
    {
        $guard = auth('admin');
        $this->assertStringStartsWith('login_admin-verified_', $guard->getName());
        $this->assertStringStartsWith('remember_admin-verified_', $guard->getRecallerName());
    }

    public function test_legacy_firebase_announcement_leaves_verification_rows_untouched(): void
    {
        Schema::create('phone_or_email_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('phone_or_email');
            $table->string('token');
        });

        DB::table('phone_or_email_verifications')->insert([
            'phone_or_email' => '01000000001',
            'token' => 'fixture-only',
        ]);

        $response = app(CustomerAPIAuthController::class)->firebaseAuthTokenStore();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, DB::table('phone_or_email_verifications')->count());
        $this->assertSame('fixture-only', DB::table('phone_or_email_verifications')->value('token'));
    }

    public function test_otp_registration_proof_is_bound_to_its_phone(): void
    {
        $this->mock(CustomerRepositoryInterface::class, function ($customerRepo) {
            $customerRepo->shouldNotReceive('add');
        });

        session()->put('local', 'en');
        $proof = str_repeat('a', 64);
        $proofKey = 'customer-otp-registration:' . hash('sha256', $proof);
        Cache::put($proofKey, '01000000001', now()->addMinutes(5));

        $response = app(CustomerAPIAuthController::class)->registrationWithOTP(new Request([
            'name' => 'Test Customer',
            'phone' => '01000000002',
            'temporary_token' => $proof,
            'terms_accepted' => true,
        ]));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('01000000001', Cache::get($proofKey));
    }

    public function test_cutover_revokes_legacy_verification_codes_and_seller_tokens(): void
    {
        Schema::create('phone_or_email_verifications', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('sellers', function (Blueprint $table) {
            $table->id();
            $table->string('auth_token')->nullable();
        });
        DB::table('phone_or_email_verifications')->insert(['id' => 1]);
        DB::table('sellers')->insert(['id' => 1, 'auth_token' => 'legacy-test-token']);

        (require database_path('migrations/2026_11_18_000001_invalidate_untrusted_verification_codes.php'))->up();
        (require database_path('migrations/2026_11_18_000002_revoke_legacy_seller_api_tokens.php'))->up();

        $this->assertSame(0, DB::table('phone_or_email_verifications')->count());
        $this->assertSame(1, DB::table('sellers')->count());
        $this->assertNull(DB::table('sellers')->value('auth_token'));
    }
}
