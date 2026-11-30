<?php
namespace Tests\Unit;
use App\Models\User;
use App\Services\CustomerPasswordChangeService;
use App\Http\Controllers\Customer\OrderTrackingController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB,Hash};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
class CustomerPasswordAndTrackingTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('password');$t->timestamps();});
        User::forceCreate(['id'=>1,'password'=>Hash::make('TemporaryFromAdmin123')]);
        auth('customer')->setUser(User::find(1));
    }
    public function test_wrong_current_password_and_missing_confirmation_are_rejected():void
    {
        $old=User::find(1)->password;
        foreach([['password'=>'NewPassword123','current_password'=>'wrong','password_confirmation'=>'NewPassword123'],['password'=>'NewPassword123','current_password'=>'TemporaryFromAdmin123']] as $data) {
            try { app(CustomerPasswordChangeService::class)->password(User::find(1),Request::create('/','POST',$data));$this->fail('Unverified password change'); }
            catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
            $this->assertSame($old,User::find(1)->password);
        }
    }
    public function test_admin_provided_password_can_be_replaced_and_nonpassword_edits_keep_hash():void
    {
        $user=User::find(1);$service=app(CustomerPasswordChangeService::class);
        $this->assertSame($user->password,$service->password($user,Request::create('/','POST')));
        $hash=$service->password($user,Request::create('/','POST',['password'=>'MyNewPassword123','current_password'=>'TemporaryFromAdmin123','password_confirmation'=>'MyNewPassword123']));
        $this->assertTrue(Hash::check('MyNewPassword123',$hash));
        $this->assertFalse(Hash::check('TemporaryFromAdmin123',$hash));
    }
    public function test_tracking_only_lists_customer_orders_and_rejects_another_customer_id():void
    {
        Schema::create('orders',function(Blueprint $t){$t->id();$t->unsignedBigInteger('customer_id');$t->timestamps();});
        DB::table('orders')->insert([['id'=>1,'customer_id'=>1],['id'=>2,'customer_id'=>2]]);
        $controller=app(OrderTrackingController::class);
        $this->assertSame([1],$controller->index(Request::create('/'))->getData()['orders']->pluck('id')->all());
        $this->assertContains('customer',app('router')->getRoutes()->getByName('customer.tracking.index')->gatherMiddleware());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $controller->index(Request::create('/','GET',['order_id'=>2]));
    }
    public function test_app_tracking_returns_only_customer_stages_for_the_matching_phone(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->boolean('is_guest');
            $table->string('order_group_id')->nullable();
            $table->string('order_status');
            $table->json('shipping_address_data');
        });
        DB::table('orders')->insert([
            'id' => 7, 'customer_id' => 2, 'is_guest' => 0, 'order_status' => 'out_for_delivery',
            'shipping_address_data' => json_encode(['phone' => '+201012345678', 'address' => 'private']),
        ]);

        $route = app('router')->getRoutes()->match(Request::create('/api/v1/order/customer-status', 'POST'));
        $middleware = $route->gatherMiddleware();
        $throttle = array_search('throttle:10,1,customer-order-status:', $middleware, true);
        $boundaryIndex = array_search(\App\Http\Middleware\CustomerOrderTrackingBoundary::class, $middleware, true);
        $this->assertIsInt($throttle);
        $this->assertIsInt($boundaryIndex);
        $this->assertLessThan($boundaryIndex, $throttle);
        app()->setLocale('sa');
        $boundary = app(\App\Http\Middleware\CustomerOrderTrackingBoundary::class);
        $controller = (new \ReflectionClass(\App\Http\Controllers\RestAPI\v1\OrderController::class))->newInstanceWithoutConstructor();
        $call = function (string $phone) use ($route, $boundary, $controller) {
            $request = Request::create('/api/v1/order/customer-status', 'POST', ['order_id' => 7, 'phone_number' => $phone]);
            $request->setRouteResolver(fn () => $route);

            return $boundary->handle($request, fn (Request $request) => $controller->trackCustomerStatus($request));
        };

        $response = $call('01012345678');
        $data = $response->getData(true);
        $this->assertSame(['id', 'customer_status', 'customer_status_label', 'tracking_steps'], array_keys($data));
        $this->assertCount(5, $data['tracking_steps']);
        $this->assertSame('on_the_way', $data['customer_status']);
        $this->assertSame('في الطريق للتسليم', $data['customer_status_label']);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $call('01012345679');
    }

    public function test_api_standard_password_change_validates_current_password_and_confirmation(): void
    {
        $controller = app(\App\Http\Controllers\Customer\AccountSettingsController::class);
        $request = Request::create('/api/v1/customer/account-settings/password', 'POST', [
            'current_password' => 'TemporaryFromAdmin123',
            'password' => 'NewStandardPassword123',
            'password_confirmation' => 'NewStandardPassword123',
        ]);
        $request->setUserResolver(fn ($guard) => $guard === 'api' ? User::findOrFail(1) : null);
        $route = app('router')->getRoutes()->match($request);
        $this->assertContains('auth:api', $route->gatherMiddleware());
        $this->assertSame(200, $controller->password($request, app(CustomerPasswordChangeService::class))->getStatusCode());
        $this->assertTrue(Hash::check('NewStandardPassword123', User::findOrFail(1)->password));
    }

    public function test_customer_order_lines_keep_the_snapshot_string_on_the_model_and_an_object_in_json(): void
    {
        $detail = (new \App\Models\OrderDetail())->forceFill([
            'id' => 1, 'product_id' => 2, 'product_details' => '{"id":2,"name":"QA Product","product_type":"physical"}',
        ]);
        $detail->setRelation('productAllStatus', null);
        $detail->setRelation('storage', collect());
        Schema::create('colors', function (Blueprint $table) {
            $table->string('code');
            $table->string('name');
        });
        $class = new \ReflectionClass(\App\Http\Controllers\RestAPI\v1\CustomerController::class);
        $controller = $class->newInstanceWithoutConstructor();
        $row = $class->getMethod('customerOrderLine')->invoke($controller, $detail, null);

        $this->assertIsString($detail->getAttributes()['product_details']);
        $this->assertIsArray($row['product_details']);
        $this->assertSame('QA Product', $row['product_details']['name']);
        $this->assertNull($row['reviewData']);
    }

    public function test_forgot_password_for_logged_in_customer_routes_to_support():void
    {
        $controller=(new \ReflectionClass(\App\Http\Controllers\Customer\Auth\ForgotPasswordController::class))->newInstanceWithoutConstructor();
        $response=$controller->reset_password();
        $this->assertStringContainsString('/password-help?type=customer',$response->getTargetUrl());
    }
}
