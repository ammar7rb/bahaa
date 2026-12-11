<?php

namespace Tests\Unit;

use App\Http\Controllers\Customer\Auth\CheckoutRegistrationController;
use App\Http\Controllers\RestAPI\v1\CartController;
use App\Http\Controllers\RestAPI\v1\CustomerController;
use App\Http\Controllers\Web\UserProfileController;
use App\Http\Middleware\APIGuestMiddleware;
use App\Models\User;
use App\Services\CustomerCheckoutRegistrationService;
use App\Services\CustomerThreeStepShippingService;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CustomerGuestOwnershipTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::put(CACHE_BUSINESS_SETTINGS_TABLE, collect());
        $this->withSession(['local' => 'en']);
    }

    public function test_order_info_subpages_only_load_registered_orders_for_the_signed_in_owner(): void
    {
        Schema::create('offline_payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->boolean('status');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->integer('customer_id');
            $table->boolean('is_guest');
        });
        DB::table('orders')->insert([
            ['id' => 12, 'customer_id' => 8, 'is_guest' => false],
            ['id' => 13, 'customer_id' => 7, 'is_guest' => true],
        ]);
        $this->actingAs((new User())->forceFill(['id' => 7, 'is_active' => 1]), 'customer');
        $controller = app(UserProfileController::class);
        foreach ([12, 13, 99] as $id) {
            $request = Request::create('/', 'GET', ['id' => $id]);
            $this->assertSame(route('account-oder'),
                $controller->account_order_details_seller_info($request)->getTargetUrl());
            $this->assertSame(route('account-oder'),
                $controller->account_order_details_delivery_man_info($request)->getTargetUrl());
        }
    }

    public function test_web_invoice_is_private_and_keeps_the_owner_download(): void
    {
        $route = Route::getRoutes()->getByName('generate-invoice');
        $this->assertContains('customer', $route->gatherMiddleware());
        $controller = app(UserProfileController::class);
        try {
            $controller->generate_invoice(11);
            $this->fail('A customer session is required.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }

        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->integer('customer_id');
            $table->boolean('is_guest');
        });
        Schema::create('order_edit_histories', static function (Blueprint $table): void {
            $table->id();
            $table->integer('order_id');
            $table->decimal('order_due_amount');
            $table->decimal('order_return_amount');
            $table->string('order_due_payment_status');
            $table->string('order_return_payment_status');
        });
        DB::table('orders')->insert([
            ['id' => 11, 'customer_id' => 7, 'is_guest' => false],
            ['id' => 12, 'customer_id' => 8, 'is_guest' => false],
            ['id' => 13, 'customer_id' => 7, 'is_guest' => true],
        ]);
        $this->actingAs((new User())->forceFill(['id' => 7, 'is_active' => 1]), 'customer');
        foreach ([12, 13, 99] as $id) {
            try {
                $controller->generate_invoice($id);
                $this->fail('Only a registered order owned by the customer is available.');
            } catch (ModelNotFoundException $error) {
                $this->assertSame(\App\Models\Order::class, $error->getModel());
            }
        }

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        $view = \Mockery::mock(ViewContract::class);
        $view->shouldReceive('render')->once()->andReturn('<p>Invoice fixture</p>');
        View::shouldReceive('make')->once()->withArgs(
            static fn (string $name, array $data, array $merge): bool =>
                $name === VIEW_FILE_NAMES['order_invoice'] && $data['order']->id === 11
        )->andReturn($view);
        $response = $controller->generate_invoice(11);
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="order_invoice_11.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_protected_guest_address_list_accepts_only_the_bound_guest_session(): void
    {
        $token = $this->createGuestSessions();
        Schema::create('shipping_addresses', static function (Blueprint $table): void {
            $table->id();
            $table->integer('customer_id');
            $table->boolean('is_guest');
        });
        DB::table('shipping_addresses')->insert([
            ['id' => 11, 'customer_id' => 7, 'is_guest' => true],
            ['id' => 12, 'customer_id' => 8, 'is_guest' => true],
            ['id' => 13, 'customer_id' => 7, 'is_guest' => false],
        ]);
        $middleware = new APIGuestMiddleware();
        $controller = app(CustomerController::class);
        $list = fn (Request $request) => $controller->address_list($request);

        foreach ([[7, null], [8, $token], [9, $token]] as [$id, $credential]) {
            $request = Request::create('/api/v1/customer/address/list', 'GET', ['guest_id' => $id]);
            if ($credential !== null) {
                $request->headers->set('X-Guest-Token', $credential);
            }
            $response = $middleware->handle($request, $list, 'owned');
            $this->assertSame(403, $response->getStatusCode());
            $this->assertSame('guest_session_required', $response->getData(true)['errors'][0]['code']);
        }

        $request = Request::create('/api/v1/customer/address/list', 'GET', ['guest_id' => '7'], [], [], [
            'HTTP_X_GUEST_TOKEN' => $token,
        ]);
        $response = $middleware->handle($request, $list, 'owned');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([11], array_column($response->getData(true), 'id'));

        $public = Request::create('/api/v1/products/latest', 'GET', ['guest_id' => 9]);
        $this->assertSame(204, $middleware->handle($public, fn () => response()->noContent())->getStatusCode());
    }

    public function test_cart_selection_updates_only_the_current_shopper_items(): void
    {
        $token = $this->createGuestSessions();
        $this->createCarts();
        $this->mock(CustomerThreeStepShippingService::class, function ($shipping): void {
            $shipping->shouldReceive('isEnabled')->andReturnFalse();
        });
        $request = Request::create('/api/v1/cart/select-cart-items', 'POST', [
            'guest_id' => 7, 'ids' => [11, 12, 13], 'action' => 'checked',
        ], [], [], ['HTTP_X_GUEST_TOKEN' => $token]);
        $response = (new APIGuestMiddleware())->handle(
            $request,
            fn (Request $scoped) => app(CartController::class)->updateCheckedCartItems($scoped),
            'owned'
        );
        $this->assertSame(200, $response->getStatusCode());
        $this->assertEquals([1, 0, 0], DB::table('carts')->orderBy('id')->pluck('is_checked')->all());
    }

    public function test_guest_cart_merge_requires_ownership_and_can_be_retried(): void
    {
        $token = $this->createGuestSessions();
        $this->createCarts();
        Schema::create('users', static fn (Blueprint $table) => $table->id());
        DB::table('users')->insert(['id' => 25]);
        $customer = (new User())->forceFill(['id' => 25]);
        $controller = app(CartController::class);

        $request = Request::create('/api/v1/cart/get-merge-guest-cart', 'POST', ['cart_guest_id' => 7]);
        $request->setUserResolver(fn () => $customer);
        try {
            $controller->getMergeGuestCart($request);
            $this->fail('A merge needs proof of ownership of the guest cart.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertDatabaseHas('carts', ['id' => 11, 'customer_id' => 7, 'is_guest' => 1]);
        $request->headers->set('X-Guest-Token', $token);
        $this->assertSame(200, $controller->getMergeGuestCart($request)->getStatusCode());
        $this->assertSame(200, $controller->getMergeGuestCart($request)->getStatusCode());
        $this->assertDatabaseHas('carts', ['id' => 11, 'customer_id' => 25, 'is_guest' => 0]);
        $this->assertDatabaseHas('carts', ['id' => 12, 'customer_id' => 8, 'is_guest' => 1]);
    }

    public function test_checkout_registration_requires_proof_before_creating_the_customer(): void
    {
        $service = $this->mock(CustomerCheckoutRegistrationService::class);
        $service->shouldNotReceive('register');
        $request = Request::create('/api/v1/auth/checkout-register', 'POST', ['guest_id' => 7]);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('A verified guest session is required.');
        app(CheckoutRegistrationController::class)->apiStore($request, $service);
    }

    private function createGuestSessions(): string
    {
        Schema::create('guest_users', static function (Blueprint $table): void {
            $table->id();
            $table->string('access_token_hash')->nullable();
        });
        $token = str_repeat('a', 64);
        DB::table('guest_users')->insert([
            ['id' => 7, 'access_token_hash' => hash('sha256', $token)],
            ['id' => 8, 'access_token_hash' => hash('sha256', str_repeat('b', 64))],
            ['id' => 9, 'access_token_hash' => null],
        ]);
        return $token;
    }

    private function createCarts(): void
    {
        Schema::create('carts', static function (Blueprint $table): void {
            $table->id();
            $table->integer('customer_id');
            $table->boolean('is_guest');
            $table->string('cart_group_id');
            $table->integer('seller_id')->default(0);
            $table->string('seller_is')->default('admin');
            $table->integer('product_id')->default(1);
            $table->string('variant')->default('');
            $table->boolean('is_checked')->default(false);
            $table->timestamps();
        });
        DB::table('carts')->insert([
            ['id' => 11, 'customer_id' => 7, 'is_guest' => true, 'cart_group_id' => 'guest-7'],
            ['id' => 12, 'customer_id' => 8, 'is_guest' => true, 'cart_group_id' => 'guest-8'],
            ['id' => 13, 'customer_id' => 7, 'is_guest' => false, 'cart_group_id' => 'customer-7'],
        ]);
    }
}

