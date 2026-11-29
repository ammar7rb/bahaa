<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Support\CustomerOrderStage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Owner's decision (2026-11-29): one order ladder on the website and in the app. */
class CustomerOrderStageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('vendor_fulfillment_requests');
        Schema::create('vendor_fulfillment_requests', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('order_id'); $t->string('status');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('vendor_fulfillment_requests');
        parent::tearDown();
    }

    private function order(int $id, string $status, array $groupIds = []): Order
    {
        $order = new Order();
        $order->forceFill(['id' => $id, 'order_status' => $status]);
        if ($groupIds) $order->setAttribute('group_order_ids', $groupIds);
        return $order;
    }

    public function test_the_approved_five_steps_in_arabic_and_english(): void
    {
        $this->assertSame(['قيد المراجعة', 'جاري التجهيز', 'جاهز للشحن', 'في الطريق للتسليم', 'تم التسليم'],
            array_column(CustomerOrderStage::steps('review', 'ar'), 'label'));
        $this->assertSame('Ready to ship', CustomerOrderStage::label('ready', 'en'));
    }

    public function test_status_maps_to_stage_and_ready_needs_every_vendor_part(): void
    {
        $this->assertSame('review', CustomerOrderStage::attach($this->order(1, 'confirmed'))->customer_status);
        $this->assertSame('on_the_way', CustomerOrderStage::attach($this->order(2, 'out_for_delivery'))->customer_status);

        DB::table('vendor_fulfillment_requests')->insert([['order_id' => 3, 'status' => 'ready'], ['order_id' => 4, 'status' => 'preparing'], ['order_id' => 4, 'status' => 'canceled']]);
        $this->assertSame('preparing', CustomerOrderStage::attach($this->order(3, 'processing', [3, 4]))->customer_status, 'one part still preparing');
        DB::table('vendor_fulfillment_requests')->where('order_id', 4)->where('status', 'preparing')->update(['status' => 'shipping']);
        $order = CustomerOrderStage::attach($this->order(3, 'processing', [3, 4]), 'ar');
        $this->assertSame('ready', $order->customer_status);
        $this->assertSame('جاهز للشحن', $order->customer_status_label);
        $this->assertSame([true, true, false, false, false], array_column($order->tracking_steps, 'done'));
        $this->assertSame(2, array_search(true, array_column($order->tracking_steps, 'current'), true));
    }

    public function test_canceled_order_has_its_own_label_and_no_ladder(): void
    {
        $order = CustomerOrderStage::attach($this->order(5, 'canceled'), 'ar');
        $this->assertSame('ملغي', $order->customer_status_label);
        $this->assertSame([], $order->tracking_steps);
    }
}
