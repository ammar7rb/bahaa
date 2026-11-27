<?php

namespace Tests\Unit;

use App\Http\Middleware\RestrictSuspendedAccounts;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The customer and vendor apps get the same rules as the website (review 1). */
class AppParityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('f_name')->nullable(); $t->string('phone')->nullable(); $t->string('email')->nullable();
            $t->string('password')->nullable(); $t->boolean('is_active')->default(true); $t->timestamp('account_deleted_at')->nullable(); $t->timestamps();
        });
        Schema::create('sellers', function (Blueprint $t) {
            $t->id(); $t->string('phone')->nullable(); $t->string('email')->nullable(); $t->string('status')->default('approved');
            $t->string('auth_token')->nullable(); $t->timestamps();
        });
        Schema::create('contacts', function (Blueprint $t) {
            $t->id(); foreach (['name', 'email', 'mobile_number', 'subject', 'message', 'sender_type'] as $c) $t->string($c)->nullable();
            $t->string('mobile_support_token_hash', 64)->nullable()->unique(); $t->boolean('seen')->default(false); $t->timestamps();
        });
        Schema::create('contact_conversation_messages', function (Blueprint $t) { $t->id(); $t->integer('contact_id'); $t->string('sender', 20); $t->text('body'); $t->timestamps(); });
        DB::table('users')->insert(['id' => 1, 'f_name' => 'سارة', 'phone' => '01012345678', 'is_active' => 0]);
    }

    private function api(string $uri): mixed
    {
        $request = Request::create($uri, 'GET');
        $request->headers->set('Authorization', 'Bearer token');
        auth('api')->setUser(User::find(1));
        return (new RestrictSuspendedAccounts)->handle($request, fn () => response('ok'));
    }

    public function test_a_suspended_customer_app_reaches_only_support_and_notifications(): void
    {
        $this->assertSame('ok', $this->api('/api/v1/customer/support-ticket/get')->getContent());
        $this->assertSame('ok', $this->api('/api/v1/notifications')->getContent());
        $this->assertSame('ok', $this->api('/api/v1/auth/login')->getContent());
        // Catalog reads stay open; cart and account calls do not.
        $this->assertSame('ok', $this->api('/api/v1/products/latest')->getContent());
        $this->assertSame(403, $this->api('/api/v1/cart')->getStatusCode());
        $blocked = $this->api('/api/v1/cart/add');
        $this->assertSame(403, $blocked->getStatusCode());
        $this->assertTrue($blocked->getData(true)['account_suspended']);
    }

    public function test_an_active_customer_app_is_not_limited(): void
    {
        DB::table('users')->where('id', 1)->update(['is_active' => 1]);
        $this->assertSame('ok', $this->api('/api/v1/cart/add')->getContent());
    }

    public function test_a_suspended_vendor_app_reaches_only_the_support_inbox(): void
    {
        $token = str_repeat('x', 40);
        DB::table('sellers')->insert(['id' => 5, 'status' => 'suspended', 'auth_token' => hash('sha256', $token)]);
        $middleware = app(\App\Http\Middleware\SellerApiAuthMiddleware::class);
        $call = function (string $uri) use ($middleware, $token) {
            $request = Request::create($uri, 'GET');
            $request->headers->set('authorization', 'Bearer '.$token);
            return $middleware->handle($request, fn () => response('ok'));
        };
        $this->assertSame('ok', $call('/api/v3/seller/inbox/support')->getContent());
        $blocked = $call('/api/v3/seller/products/list');
        $this->assertSame(403, $blocked->getStatusCode());
        $this->assertSame('account_suspended', $blocked->getData(true)['errors'][0]['code']);
    }

    public function test_the_vendor_app_password_request_needs_only_name_and_phone(): void
    {
        $controller = new \App\Http\Controllers\RestAPI\v3\seller\auth\SupportConversationController();
        $request = Request::create('/', 'POST', ['name' => 'محمود', 'mobile_number' => '+201198765432', 'message' => 'x']);
        $request->headers->set('X-Support-Token', str_repeat('a', 64));
        app()->instance('request', $request);
        $controller->create($request);
        $contact = DB::table('contacts')->first();
        $this->assertSame('01198765432', $contact->mobile_number);
        $this->assertSame('', (string) $contact->email);
        $this->assertStringContainsString('الاسم: محمود', $contact->message);

        $bad = Request::create('/', 'POST', ['name' => 'x', 'mobile_number' => '123', 'message' => 'x']);
        $bad->headers->set('X-Support-Token', str_repeat('b', 64));
        app()->instance('request', $bad);
        $this->expectException(ValidationException::class);
        $controller->create($bad);
    }
}
