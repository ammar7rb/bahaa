<?php

namespace Tests\Unit;

use App\Events\OrderStatusEvent;
use App\Listeners\OrderStatusListener;
use App\Models\Order;
use App\Services\CustomerCommunicationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A vendor's cancellation never reaches the customer; the customer's or the admin's own cancellation does. */
class VendorCancellationSilenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('notifications', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->string('customer_event_key')->nullable()->unique();
            $t->string('sent_to'); $t->string('sent_by'); $t->string('title'); $t->text('description');
            $t->string('image')->default(''); $t->integer('status')->default(1); $t->integer('notification_count')->default(1); $t->timestamps();
        });
        Schema::create('order_logistics_events', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('order_id'); $t->string('event_type')->default('status'); $t->string('order_status')->nullable();
            $t->string('actor_type')->nullable(); $t->unsignedBigInteger('actor_id')->nullable(); $t->timestamps();
        });
    }

    private function order(int $id, string $status = 'canceled'): Order
    {
        $order = new Order();
        $order->setRawAttributes(['id' => $id, 'customer_id' => 5, 'is_guest' => 0, 'order_status' => $status, 'updated_at' => now()], true);
        return $order;
    }

    private function canceledBy(int $orderId, string $actor): void
    {
        DB::table('order_logistics_events')->insert(['order_id' => $orderId, 'order_status' => 'canceled', 'actor_type' => $actor, 'created_at' => now()]);
    }

    public function test_vendor_or_system_cancellation_is_silent_for_the_customer(): void
    {
        $service = app(CustomerCommunicationService::class);
        foreach ([11 => 'seller', 12 => 'system'] as $orderId => $actor) {
            $this->canceledBy($orderId, $actor);
            $this->assertTrue($service->canceledByVendor($this->order($orderId)));
            $service->recordOrderStatus($this->order($orderId));
        }
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_customer_and_admin_cancellations_still_notify(): void
    {
        $service = app(CustomerCommunicationService::class);
        $this->canceledBy(21, 'customer');
        $this->canceledBy(22, 'admin');
        $service->recordOrderStatus($this->order(21));
        $service->recordOrderStatus($this->order(22));
        $this->assertSame(2, DB::table('notifications')->count());
        $this->assertFalse($service->canceledByVendor($this->order(23, 'processing')), 'only a cancellation can be silenced');
    }

    public function test_listener_sends_nothing_for_a_vendor_cancellation(): void
    {
        $this->canceledBy(31, 'seller');
        // The push part would fail without its tables; returning early is what keeps the customer uninformed.
        app(OrderStatusListener::class)->handle(new OrderStatusEvent('canceled', 'customer', $this->order(31)));
        $this->assertSame(0, DB::table('notifications')->count());
    }
}
