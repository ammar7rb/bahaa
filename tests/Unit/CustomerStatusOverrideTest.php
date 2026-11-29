<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\CustomerCommunicationService;
use App\Services\CustomerOrderGroupService;
use App\Services\CustomerStatusOverrideService;
use App\Services\ShipmentTrackingBoardService;
use DomainException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Shipment tracking: the administration forces only what the customer sees. */
class CustomerStatusOverrideTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['orders', 'order_details', 'order_logistics_events', 'notifications', 'users', 'sellers', 'shops'] as $table) Schema::dropIfExists($table);
        Schema::create('orders', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->boolean('is_guest')->default(0); $t->string('order_status');
            $t->string('order_group_id')->nullable(); $t->unsignedBigInteger('seller_id')->nullable(); $t->string('seller_is')->nullable();
            $t->string('shipping_responsible_party')->nullable(); $t->string('shipment_reference')->nullable();
            $t->string('third_party_delivery_tracking_id')->nullable(); $t->timestamps();
        });
        Schema::create('order_details', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('order_id'); $t->text('product_details')->nullable(); });
        Schema::create('order_logistics_events', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('order_id'); $t->string('event_type')->nullable(); $t->string('order_status')->nullable();
            $t->string('actor_type')->nullable(); $t->unsignedBigInteger('actor_id')->nullable(); $t->text('note')->nullable();
            $t->json('metadata')->nullable(); $t->timestamps();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->string('customer_event_key')->nullable()->unique();
            $t->string('sent_to'); $t->string('sent_by'); $t->string('title'); $t->text('description');
            $t->string('image')->default(''); $t->integer('status')->default(1); $t->integer('notification_count')->default(1); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('f_name')->nullable(); $t->string('l_name')->nullable(); $t->string('phone')->nullable(); $t->string('cm_firebase_token')->nullable(); });
        Schema::create('sellers', function (Blueprint $t) { $t->id(); $t->string('f_name')->nullable(); $t->string('l_name')->nullable(); });
        Schema::create('shops', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('seller_id')->nullable(); $t->string('name')->nullable(); });
        foreach ([[100, 'processing', 'g-1'], [101, 'processing', 'g-1'], [200, 'delivered', 'g-2']] as [$id, $status, $group]) {
            DB::table('orders')->insert(['id' => $id, 'customer_id' => 5, 'order_status' => $status, 'order_group_id' => $group, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function shown(int $id): string
    {
        return app(CustomerOrderGroupService::class)->forCustomer(Order::whereKey($id)->get())->first()->order_status;
    }

    public function test_forcing_changes_only_what_the_customer_sees_and_notifies_once(): void
    {
        $service = app(CustomerStatusOverrideService::class);
        $this->assertSame('out_for_delivery', $service->change(Order::findOrFail(101), 'out_for_delivery', 1));

        $this->assertSame('processing', DB::table('orders')->where('id', 100)->value('order_status'), 'execution is untouched');
        $this->assertSame('out_for_delivery', $this->shown(100));
        $this->assertSame('out_for_delivery', $this->shown(101));
        $notice = DB::table('notifications')->get();
        $this->assertCount(1, $notice, 'one checkout, one notice');
        $this->assertStringStartsWith('order-status-100-admin-', $notice[0]->customer_event_key);
        $this->assertSame('حالة طلبك: في الطريق للتسليم', $notice[0]->description);
    }

    public function test_a_forced_value_is_never_saved_and_vendor_steps_stay_quiet(): void
    {
        app(CustomerStatusOverrideService::class)->change(Order::findOrFail(100), 'out_for_delivery', 1);
        $order = app(CustomerStatusOverrideService::class)->apply(Order::whereKey(100)->get())->first();
        $this->assertSame('out_for_delivery', $order->order_status);
        $order->shipment_reference = 'SHP-1';
        $order->save();
        $this->assertSame('processing', DB::table('orders')->where('id', 100)->value('order_status'));

        $communication = app(CustomerCommunicationService::class);
        $this->assertTrue($communication->silentForCustomer(Order::findOrFail(100)));
        DB::table('orders')->where('id', 100)->update(['order_status' => 'delivered']);
        $this->assertFalse($communication->silentForCustomer(Order::findOrFail(100)), 'a real delivery still reaches the customer');
        $this->assertSame('delivered', $this->shown(100), 'a real final status wins');
    }

    public function test_returning_to_automatic_and_closed_orders(): void
    {
        $service = app(CustomerStatusOverrideService::class);
        $service->change(Order::findOrFail(100), 'delivered', 1);
        $this->assertSame('processing', $service->change(Order::findOrFail(100), null, 1));
        $this->assertSame('processing', $this->shown(100));
        $this->assertSame([], $service->effective());

        $this->expectException(DomainException::class);
        $service->change(Order::findOrFail(200), 'processing', 1);
    }

    public function test_the_board_groups_a_checkout_and_files_it_under_the_visible_status(): void
    {
        app(CustomerStatusOverrideService::class)->change(Order::findOrFail(100), 'out_for_delivery', 1);
        $board = app(ShipmentTrackingBoardService::class)->paginate('', 'out_for_delivery', false, 25);

        $this->assertSame(1, $board['counts']['out_for_delivery']);
        $this->assertSame(0, $board['counts']['processing']);
        $this->assertSame(1, $board['counts']['delivered']);
        $this->assertSame(1, $board['forcedCount']);
        $row = $board['shipments']->first();
        $this->assertSame(100, (int) $row->lead->id);
        $this->assertSame('processing', $row->realStatuses[101]);
        $this->assertTrue($row->isForced && $row->canChange);
    }
}
