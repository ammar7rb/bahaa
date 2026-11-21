<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\OrderLogisticsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderLogisticsEventKeyTest extends TestCase
{
    public function test_an_event_recorded_twice_with_the_same_key_does_not_fail(): void
    {
        Schema::create('orders', function (Blueprint $t) { $t->id(); $t->string('order_status')->default('pending'); $t->timestamps(); });
        Schema::create('order_logistics_events', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('order_id'); $t->string('event_type'); $t->string('order_status')->nullable();
            $t->string('event_key', 191)->nullable()->unique(); $t->string('actor_type')->nullable(); $t->unsignedBigInteger('actor_id')->nullable();
            $t->text('note')->nullable(); $t->json('metadata')->nullable(); $t->timestamps();
        });
        DB::table('orders')->insert(['id' => 1]);
        $order = Order::findOrFail(1);
        $service = app(OrderLogisticsService::class);
        // An order unlocked by the old rule, closed again, then unlocked by the vendor.
        $service->record($order, 'vendor_fulfillment_unlocked', 'system', 8, 'first', null, ['event_key' => 'vendor-fulfillment-8-unlocked']);
        $service->record($order, 'vendor_fulfillment_unlocked', 'seller', 8, 'second', null, ['event_key' => 'vendor-fulfillment-8-unlocked']);
        $this->assertSame(1, DB::table('order_logistics_events')->count());
    }
}
