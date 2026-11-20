<?php

namespace Tests\Unit;

use App\Http\Controllers\RestAPI\v1\OrderController;
use App\Http\Controllers\Web\UserProfileController;
use App\Http\Requests\API\v1\RefundStoreRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerRefundOwnershipTest extends TestCase
{
    public function test_api_and_web_reject_other_customers_orders_and_guest_id_collisions(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->boolean('is_guest');
        });
        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('delivery_status');
        });
        Schema::create('storages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('data_id');
            $table->string('data_type');
        });
        DB::table('orders')->insert([
            ['id' => 1, 'customer_id' => 7, 'is_guest' => false],
            ['id' => 2, 'customer_id' => 8, 'is_guest' => false],
            ['id' => 3, 'customer_id' => 7, 'is_guest' => true],
        ]);
        DB::table('order_details')->insert([
            ['id' => 11, 'order_id' => 1, 'delivery_status' => 'pending'],
            ['id' => 12, 'order_id' => 2, 'delivery_status' => 'pending'],
            ['id' => 13, 'order_id' => 3, 'delivery_status' => 'pending'],
        ]);
        Cache::put(CACHE_BUSINESS_SETTINGS_TABLE, collect());
        $this->withSession(['local' => 'en']);
        view()->addLocation(resource_path('themes/default'));
        $user = new User();
        $user->id = 7;
        $this->actingAs($user, 'customer');
        $api = app(OrderController::class);
        $web = app(UserProfileController::class);

        $ownerRequest = Request::create('/', 'GET', ['order_details_id' => 11]);
        $ownerRequest->setUserResolver(fn () => $user);
        $this->assertSame(200, $api->refund_request($ownerRequest)->getStatusCode());
        $this->assertSame(11, $web->refund_request($ownerRequest, 11)->getData()['order_details']->id);

        foreach ([12, 13] as $lineId) {
            $get = Request::create('/', 'GET', ['id' => $lineId, 'order_details_id' => $lineId]);
            $get->setUserResolver(fn () => $user);
            $input = ['order_details_id' => $lineId, 'amount' => 10, 'refund_reason' => 'Test'];
            $post = RefundStoreRequest::create('/', 'POST', $input);
            $post->setUserResolver(fn () => $user);

            $this->assertOrderLineNotFound(fn () => $api->refund_request($get));
            $this->assertOrderLineNotFound(fn () => $api->refund_details($get));
            $this->assertOrderLineNotFound(fn () => $api->store_refund($post));
            $this->assertOrderLineNotFound(fn () => $web->refund_request($get, $lineId));
            $this->assertOrderLineNotFound(fn () => $web->refund_details($lineId));
            $this->assertOrderLineNotFound(fn () => $web->store_refund(Request::create('/', 'POST', $input)));
        }
    }

    private function assertOrderLineNotFound(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected the order line to be inaccessible.');
        } catch (ModelNotFoundException $error) {
            $this->assertSame(\App\Models\OrderDetail::class, $error->getModel());
        }
    }
}
