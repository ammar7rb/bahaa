<?php

namespace Tests\Feature;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Http\Controllers\RestAPI\v1\auth\CustomerAPIAuthController;
use App\Http\Controllers\RestAPI\v3\seller\shippingController;
use App\Http\Controllers\Vendor\Auth\RegisterController as VendorRegisterController;
use App\Http\Middleware\SecurityHeaders;
use App\Services\CustomerThreeStepShippingService;
use App\Utils\ImageManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHotfixTest extends TestCase
{
    public function test_production_security_headers_are_applied_to_https_responses(): void
    {
        app()->instance('env', 'production');
        $headers = new SecurityHeaders();
        $next = fn () => response('fixture')->header('X-Powered-By', 'Test');
        $response = $headers->handle(Request::create('https://sigma-eg.net/login/admin'), $next);

        $this->assertSame('max-age=31536000', $response->headers->get('Strict-Transport-Security'));
        $this->assertStringContainsString("object-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertFalse($response->headers->has('X-Powered-By'));

        $response = $headers->handle(Request::create('http://sigma-eg.net/'), $next);
        $this->assertFalse($response->headers->has('Strict-Transport-Security'));
    }

    public function test_registration_image_stores_only_a_new_raster_file(): void
    {
        config(['filesystems.disks.default' => 'public']);
        Storage::fake('public');
        $image = UploadedFile::fake()->image('original-logo.png', 10, 10);

        $filename = ImageManager::uploadPublicRegistrationImage('shop/', $image);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{24}\.(webp|png)$/', $filename);
        $this->assertSame(['shop/' . $filename], Storage::disk('public')->allFiles('shop/'));
        $this->assertNotFalse(getimagesizefromstring(Storage::disk('public')->get('shop/' . $filename)));
    }

    public function test_cors_disallows_unlisted_browser_origins(): void
    {
        config(['cors.allowed_origins' => ['https://sigma-eg.net']]);
        $middleware = app(HandleCors::class);

        foreach (['https://sigma-eg.net' => true, 'https://unlisted.example' => false] as $origin => $allowed) {
            $request = Request::create('/api/v1/config', 'OPTIONS', [], [], [], [
                'HTTP_ORIGIN' => $origin,
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            ]);
            $response = $middleware->handle($request, fn () => response()->noContent());
            $this->assertSame($allowed, $response->headers->get('Access-Control-Allow-Origin') === $origin);
            $this->assertFalse($response->headers->has('Access-Control-Allow-Credentials'));
        }
    }

    public function test_registration_contact_preflight_validates_format_without_reading_accounts(): void
    {
        $request = Request::create('/vendor/registration/check-availability', 'GET', [
            'phone' => '01000000001',
            'email' => 'seller-fixture@example.test',
        ]);

        $response = app(VendorRegisterController::class)->checkAvailability($request);

        $this->assertSame(['available' => true, 'errors' => []], $response->getData(true));
    }

    public function test_seller_shipping_updates_only_owned_rows_and_rolls_back_mixed_batches(): void
    {
        Schema::create('category_shipping_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('seller_id');
            $table->decimal('cost', 10, 2);
            $table->boolean('multiply_qty');
            $table->timestamps();
        });
        DB::table('category_shipping_costs')->insert([
            ['id' => 1, 'seller_id' => 101, 'cost' => 10, 'multiply_qty' => false],
            ['id' => 2, 'seller_id' => 202, 'cost' => 10, 'multiply_qty' => false],
            ['id' => 3, 'seller_id' => 0, 'cost' => 10, 'multiply_qty' => false],
        ]);
        $this->mock(CustomerThreeStepShippingService::class, function ($shipping) {
            $shipping->shouldReceive('isEnabled')->andReturnFalse();
        });
        session()->put('local', 'ar');
        $shipping = app(shippingController::class);

        $request = Request::create('/seller-shipping-fixture', 'POST', ['ids' => [1], 'cost' => [20], 'multiply_qty' => [false]]);
        $request['seller'] = ['id' => 101];
        $this->assertSame(200, $shipping->set_category_cost($request)->getStatusCode());

        foreach ([2, 3] as $foreignId) {
            $request = Request::create('/seller-shipping-fixture', 'POST', ['ids' => [1, $foreignId], 'cost' => [30, 30], 'multiply_qty' => [false, false]]);
            $request['seller'] = ['id' => 101];
            try {
                $shipping->set_category_cost($request);
                $this->fail('A shipping cost outside the seller account was accepted.');
            } catch (ModelNotFoundException) {
                $this->assertSame(20, (int) DB::table('category_shipping_costs')->find(1)->cost);
                $this->assertSame(10, (int) DB::table('category_shipping_costs')->find($foreignId)->cost);
            }
        }
    }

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
