<?php

namespace Tests\Unit;

use App\Http\Controllers\Web\PasswordHelpController;
use App\Http\Middleware\RestrictSuspendedAccounts;
use App\Models\Admin;
use App\Models\Seller;
use App\Models\User;
use App\Rules\UniqueAccountEmail;
use App\Rules\UniqueCustomerPhone;
use App\Rules\UniqueSellerPhone;
use App\Services\AdminAccountPasswordService;
use App\Services\CustomerCheckoutRegistrationService;
use App\Services\CustomerPasswordRecoveryService;
use App\Services\EgyptPhoneService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Review file "مراجعه1", points 1–12: accounts, suspension and forgotten passwords. */
class AccountReviewRound1Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name')->nullable(); $t->string('f_name')->nullable(); $t->string('l_name')->nullable();
            $t->string('email')->nullable(); $t->string('phone')->nullable(); $t->string('canonical_phone')->nullable();
            $t->string('password')->nullable(); $t->string('remember_token')->nullable(); $t->boolean('is_active')->default(true);
            $t->timestamp('account_deleted_at')->nullable(); $t->timestamps();
        });
        Schema::create('sellers', function (Blueprint $t) {
            $t->id(); $t->string('f_name')->nullable(); $t->string('l_name')->nullable(); $t->string('email')->nullable();
            $t->string('phone')->nullable(); $t->string('password')->nullable(); $t->string('remember_token')->nullable();
            $t->string('auth_token')->nullable(); $t->string('status')->default('approved'); $t->timestamps();
        });
        Schema::create('contacts', function (Blueprint $t) {
            $t->id(); foreach (['name', 'email', 'mobile_number', 'subject', 'message', 'sender_type'] as $c) $t->string($c)->nullable();
            $t->string('mobile_support_token_hash', 64)->nullable()->unique(); $t->boolean('seen')->default(false); $t->text('reply')->nullable(); $t->timestamps();
        });
        Schema::create('contact_conversation_messages', function (Blueprint $t) { $t->id(); $t->integer('contact_id'); $t->string('sender', 20); $t->text('body'); $t->timestamps(); });
        (require database_path('migrations/2026_10_14_190000_customer_admin_password_recovery.php'))->up();
        Schema::create('customer_profile_changes', function (Blueprint $t) {
            $t->id(); $t->integer('customer_id'); $t->string('actor_type'); $t->integer('actor_id')->nullable(); $t->string('subject_type');
            $t->integer('subject_id'); $t->string('action'); $t->text('changes'); $t->timestamp('created_at');
        });

        DB::table('users')->insert(['id' => 1, 'f_name' => 'سارة', 'phone' => '01012345678', 'canonical_phone' => '01012345678', 'email' => 'Sara@Example.test', 'password' => Hash::make('old-pass')]);
        DB::table('sellers')->insert(['id' => 5, 'f_name' => 'محمود', 'phone' => '01198765432', 'email' => 'shop@example.test', 'password' => Hash::make('old-pass')]);
    }

    private function fails(array $data, array $rules): array
    {
        $v = Validator::make($data, $rules);
        return $v->fails() ? $v->errors()->all() : [];
    }

    // 1. One phone and one email for one account only.

    public function test_a_customer_cannot_sign_up_with_a_vendor_phone_or_email(): void
    {
        $errors = $this->fails(['phone' => '01198765432'], ['phone' => [new UniqueCustomerPhone]]);
        $this->assertStringContainsString('مسجل لحساب تاجر', $errors[0] ?? '');
        $errors = $this->fails(['email' => 'SHOP@example.test'], ['email' => [UniqueAccountEmail::customer()]]);
        $this->assertStringContainsString('مسجل لحساب تاجر', $errors[0] ?? '');
        $this->assertSame([], $this->fails(['phone' => '01055555555', 'email' => 'new@example.test'],
            ['phone' => [new UniqueCustomerPhone], 'email' => [UniqueAccountEmail::customer()]]));
    }

    public function test_a_vendor_cannot_sign_up_with_a_customer_phone_in_any_format_or_email(): void
    {
        $errors = $this->fails(['phone' => '+201012345678'], ['phone' => [new UniqueSellerPhone]]);
        $this->assertStringContainsString('مسجل لحساب عميل', $errors[0] ?? '');
        $errors = $this->fails(['email' => 'sara@example.test'], ['email' => [UniqueAccountEmail::vendor()]]);
        $this->assertStringContainsString('مسجل لحساب عميل', $errors[0] ?? '');
    }

    public function test_an_account_keeping_its_own_values_can_still_save_its_profile(): void
    {
        // Imagine data duplicated before this rule: the vendor still owns the same email.
        DB::table('sellers')->where('id', 5)->update(['email' => 'sara@example.test']);
        $this->assertSame([], $this->fails(['email' => 'sara@example.test', 'phone' => '01198765432'],
            ['email' => [UniqueAccountEmail::vendor(5)], 'phone' => [new UniqueSellerPhone(5)]]));
        // Changing to someone else's value is refused.
        $this->assertNotEmpty($this->fails(['phone' => '01012345678'], ['phone' => [new UniqueSellerPhone(5)]]));
    }

    public function test_checkout_sign_up_refuses_a_vendor_phone(): void
    {
        $this->expectException(ValidationException::class);
        app(CustomerCheckoutRegistrationService::class)->register(['name' => 'عميل', 'phone' => '01198765432', 'password' => '123456']);
    }

    // 4. The owner's decision: vendors sign up without a shop name or address.

    public function test_vendor_sign_up_never_requires_shop_name_or_address(): void
    {
        foreach ([new \App\Http\Requests\Vendor\VendorAddRequest, new \App\Http\Requests\API\v3\SellerRegistrationRequest] as $request) {
            $rules = $request->rules();
            $this->assertContains('nullable', explode('|', $rules['shop_name']));
            $this->assertContains('nullable', explode('|', $rules['shop_address']));
        }
    }

    // 2. A suspended account signs in but can only message the administration.

    private function through(string $routeName, string $uri, bool $json = false)
    {
        $request = Request::create($uri, 'GET');
        if ($json) $request->headers->set('Accept', 'application/json');
        $route = (new Route('GET', ltrim($uri, '/'), fn () => 'ok'))->name($routeName);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        return (new RestrictSuspendedAccounts)->handle($request, fn () => response('page'));
    }

    public function test_a_suspended_customer_reaches_only_support_pages(): void
    {
        DB::table('users')->where('id', 1)->update(['is_active' => 0]);
        auth('customer')->setUser(User::find(1));

        $this->assertSame('page', $this->through('account-tickets', '/account-tickets')->getContent());
        $this->assertSame('page', $this->through('support-ticket.index', '/support-ticket/4')->getContent());
        $this->assertSame('page', $this->through('customer.suspended', '/account-suspended')->getContent());

        $redirect = $this->through('checkout-details', '/checkout-details');
        $this->assertSame(route('customer.suspended'), $redirect->getTargetUrl());
        $json = $this->through('cart.add', '/cart/add', true);
        $this->assertSame(403, $json->getStatusCode());
        $this->assertSame('account_suspended', $json->getData(true)['code']);
    }

    private function request(string $method, string $routeName, string $uri, array $middleware = [], bool $json = false)
    {
        $request = Request::create($uri, $method);
        if ($json) $request->headers->set('Accept', 'application/json');
        $route = (new Route($method, ltrim($uri, '/'), fn () => 'ok'))->name($routeName)->middleware($middleware);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        return (new RestrictSuspendedAccounts)->handle($request, fn () => response('page'));
    }

    public function test_a_suspended_customer_browses_the_store_but_cannot_act(): void
    {
        DB::table('users')->where('id', 1)->update(['is_active' => 0]);
        auth('customer')->setUser(User::find(1));

        // Store pages open to visitors stay open, including read-only helpers like the variant price.
        $this->assertSame('page', $this->request('GET', 'home', '/')->getContent());
        $this->assertSame('page', $this->request('GET', 'product', '/product/syringe')->getContent());
        $this->assertSame('page', $this->request('POST', 'cart.variant_price', '/cart/variant_price', [], true)->getContent());
        // Cart, wishlist and account pages show the suspension page.
        $this->assertSame(route('customer.suspended'), $this->request('GET', 'shop-cart', '/shop-cart')->getTargetUrl());
        $this->assertSame(route('customer.suspended'), $this->request('GET', 'user-account', '/user-account', ['customer'])->getTargetUrl());
        // Actions are refused with the message: a form goes back, a script gets the code.
        $form = $this->request('POST', 'review.store', '/review');
        $this->assertTrue($form->isRedirect());
        $this->assertNotSame(route('customer.suspended'), $form->getTargetUrl());
        $this->assertSame(RestrictSuspendedAccounts::CUSTOMER_MESSAGE, session('account_suspended_message'));
        $script = $this->request('POST', 'cart.add', '/cart/add', [], true);
        $this->assertSame(403, $script->getStatusCode());
        $this->assertSame('account_suspended', $script->getData(true)['code']);
    }

    public function test_an_active_customer_is_not_restricted(): void
    {
        auth('customer')->setUser(User::find(1));
        $this->assertSame('page', $this->through('checkout-details', '/checkout-details')->getContent());
    }

    public function test_a_suspended_vendor_reaches_only_the_support_chat(): void
    {
        DB::table('sellers')->where('id', 5)->update(['status' => 'suspended']);
        auth('seller')->setUser(Seller::find(5));
        $this->assertSame('page', $this->through('vendor.messages.thread', '/vendor/messages/3')->getContent());
        $this->assertSame(route('vendor.suspended'), $this->through('vendor.products.list', '/vendor/products/list')->getTargetUrl());
    }

    public function test_the_customer_area_lets_a_suspended_customer_stay_signed_in(): void
    {
        DB::table('users')->where('id', 1)->update(['is_active' => 0]);
        auth('customer')->setUser(User::find(1));
        $response = (new \App\Http\Middleware\CustomerMiddleware)->handle(Request::create('/account-tickets'), fn () => response('page'));
        $this->assertSame('page', $response->getContent());
        $this->assertTrue(auth('customer')->check());
    }

    // 6–9. One forgot-password page for customers and vendors.

    private function submit(array $data)
    {
        $request = Request::create('/password-help', 'POST', $data);
        $request->setLaravelSession(app('session')->driver());
        app()->instance('request', $request);
        return app(PasswordHelpController::class)->store($request, app(CustomerPasswordRecoveryService::class), app(EgyptPhoneService::class));
    }

    public function test_a_vendor_request_opens_a_support_conversation_with_name_phone_and_email(): void
    {
        $response = $this->submit(['type' => 'vendor', 'name' => 'محمود', 'phone' => '+20 119 876 5432', 'email' => 'Shop@Example.test']);
        $contact = DB::table('contacts')->first();
        $this->assertSame('vendor', $contact->sender_type);
        $this->assertSame('01198765432', $contact->mobile_number);
        $this->assertSame('shop@example.test', $contact->email);
        $this->assertStringContainsString('كلمة المرور', $contact->subject);
        $this->assertStringContainsString('الاسم: محمود', DB::table('contact_conversation_messages')->value('body'));
        $this->assertSame(route('contact.conversation', $contact->id), $response->getTargetUrl());
        $this->assertContains((int) $contact->id, session('contact_conversation_ids'));
    }

    public function test_a_customer_request_is_matched_to_the_account_for_the_administration(): void
    {
        $this->submit(['type' => 'customer', 'name' => 'سارة', 'phone' => '01012345678']);
        $request = DB::table('customer_password_recovery_requests')->first();
        $this->assertSame(1, (int) $request->customer_id);
        $contact = DB::table('contacts')->find($request->contact_id);
        $this->assertSame('سارة', $contact->name);
        $this->assertSame('01012345678', $contact->mobile_number);
    }

    public function test_the_form_needs_a_name_and_a_valid_phone(): void
    {
        try {
            $this->submit(['type' => 'customer', 'name' => '', 'phone' => '123']);
            $this->fail('An incomplete request was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name', $e->errors());
            $this->assertArrayHasKey('phone', $e->errors());
        }
        $this->assertSame(0, DB::table('contacts')->count());
    }

    public function test_the_page_renders_with_the_chosen_account_type_and_no_extra_sentences(): void
    {
        if (!defined('DOMAIN_POINTED_DIRECTORY')) define('DOMAIN_POINTED_DIRECTORY', 'public');
        Schema::create('business_settings', function (Blueprint $t) { $t->id(); $t->string('type'); $t->text('value')->nullable(); $t->timestamps(); });
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $html = app(PasswordHelpController::class)->show(Request::create('/password-help', 'GET', ['type' => 'vendor']))->getContent();
        $this->assertStringContainsString('value="vendor" checked', $html);
        $this->assertStringContainsString('تحكّم في مشترياتك بذكاء ونمِّ أعمالك', $html);
        $this->assertStringContainsString('تواصل مع الدعم', $html);
        $this->assertStringContainsString('العودة لتسجيل الدخول', $html);
        $this->assertStringNotContainsString('name="message"', $html);
        $this->assertStringNotContainsString('لحماية حسابك', $html);
    }

    // 10–11. The administration sets any simple password, for customers and vendors.

    public function test_the_administration_can_set_a_short_digits_only_password(): void
    {
        $service = app(AdminAccountPasswordService::class);
        $service->reset('vendor', 5, '1234', 7);
        $service->reset('customer', 1, '1234', 7);
        $this->assertTrue(Hash::check('1234', Seller::find(5)->password));
        $this->assertTrue(Hash::check('1234', User::find(1)->password));
        $this->expectException(ValidationException::class);
        $service->reset('customer', 1, '', 7);
    }

    public function test_people_managers_can_reset_customer_and_vendor_passwords(): void
    {
        $role = new \App\Models\AdminRole(['module_access' => json_encode(['people']), 'status' => 1]);
        $admin = new Admin(); $admin->id = 9; $admin->admin_role_id = 3; $admin->setRelation('role', $role);
        auth('admin')->setUser($admin);
        $this->assertTrue(\App\Http\Controllers\Admin\Customer\PasswordRecoveryController::canReset('customer'));
        $this->assertTrue(\App\Http\Controllers\Admin\Customer\PasswordRecoveryController::canReset('vendor'));
    }

    public function test_short_passwords_are_accepted_at_vendor_login(): void
    {
        $rules = (new \App\Http\Requests\Vendor\LoginRequest)->rules();
        $this->assertStringNotContainsString('min:', is_array($rules['password']) ? implode('|', $rules['password']) : $rules['password']);
    }
}
