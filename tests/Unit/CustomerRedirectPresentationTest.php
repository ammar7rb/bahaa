<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\CustomerCommunicationService;
use App\Services\CustomerOrderGroupService;
use App\Services\VendorOfflinePaymentInputService;
use App\Models\OfflinePaymentMethod;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The customer sees one normal order: no vendor cancellation, no redirect, no extra shipment. */
class CustomerRedirectPresentationTest extends TestCase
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
            $t->id(); $t->unsignedBigInteger('order_id'); $t->string('order_status')->nullable(); $t->string('actor_type')->nullable(); $t->timestamps();
        });
        Schema::create('order_reassignment_transfers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('order_detail_id'); $t->unsignedBigInteger('source_order_id'); $t->unsignedBigInteger('target_order_id');
        });
        Schema::create('order_cancellation_settlements', function (Blueprint $t) {
            $t->id(); $t->string('operation_key'); $t->unsignedBigInteger('order_id');
        });
        Schema::create('vendor_fulfillment_requests', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('order_id'); $t->string('status');
        });
    }

    private function part(int $id, string $status, int $lines): Order
    {
        $order = new Order();
        $order->setRawAttributes(['id' => $id, 'customer_id' => 5, 'is_guest' => 0, 'order_status' => $status, 'order_group_id' => 'g-1', 'updated_at' => now()], true);
        $details = collect($lines > 0 ? range(1, $lines) : [])->map(function ($n) use ($id) {
            $line = new OrderDetail();
            $line->setRawAttributes(['id' => $id * 10 + $n, 'order_id' => $id, 'delivery_status' => 'canceled'], true);
            return $line;
        });
        return $order->setRelation('details', $details);
    }

    public function test_redirected_and_vendor_canceled_parts_look_normal_and_the_emptied_part_is_no_shipment(): void
    {
        // 100 moved its only product to 300; 200 was canceled by its vendor and still waits for a redirect.
        DB::table('order_reassignment_transfers')->insert(['order_detail_id' => 1001, 'source_order_id' => 100, 'target_order_id' => 300]);
        DB::table('order_logistics_events')->insert(['order_id' => 200, 'order_status' => 'canceled', 'actor_type' => 'seller']);
        $groups = app(CustomerOrderGroupService::class);
        $parts = $groups->forCustomer(collect([$this->part(100, 'canceled', 0), $this->part(200, 'canceled', 1), $this->part(300, 'pending', 1)]));

        $this->assertSame('processing', $parts[1]->order_status, 'a vendor cancellation is never shown');
        $this->assertSame('pending', $parts[1]->details->first()->delivery_status);
        $this->assertSame('processing', $parts[2]->order_status, 'the redirected part continues as the same order');
        $this->assertSame([200, 300], $groups->customerShipments($parts)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame('processing', $groups->status($parts));
    }

    public function test_a_refunded_vendor_cancellation_is_shown_as_canceled(): void
    {
        DB::table('order_logistics_events')->insert(['order_id' => 200, 'order_status' => 'canceled', 'actor_type' => 'seller']);
        DB::table('order_cancellation_settlements')->insert(['operation_key' => 'customer:200', 'order_id' => 200]);
        $parts = app(CustomerOrderGroupService::class)->forCustomer(collect([$this->part(200, 'canceled', 1)]));
        $this->assertSame('canceled', $parts[0]->order_status);
    }

    public function test_redirected_part_sends_no_early_update_to_the_customer(): void
    {
        DB::table('order_reassignment_transfers')->insert(['order_detail_id' => 3001, 'source_order_id' => 100, 'target_order_id' => 300]);
        $service = app(CustomerCommunicationService::class);
        foreach (['pending', 'confirmed', 'processing'] as $status) {
            $this->assertTrue($service->silentForCustomer($this->part(300, $status, 1)));
            $service->recordOrderStatus($this->part(300, $status, 1));
        }
        $this->assertSame(0, DB::table('notifications')->count());
        $this->assertFalse($service->silentForCustomer($this->part(300, 'delivered', 1)), 'delivery still reaches the customer');
    }

    public function test_sender_phone_must_be_eleven_digits(): void
    {
        $method = new OfflinePaymentMethod();
        $method->setRawAttributes(['id' => 1, 'method_informations' => json_encode([['customer_input' => 'sender_wallet_or_phone', 'is_required' => 1]])], true);
        $input = app(VendorOfflinePaymentInputService::class);
        $ok = $input->information(Request::create('/', 'POST', ['method_information' => ['sender_wallet_or_phone' => '٠١٠١٢٣٤٥٦٧٨']]), $method);
        $this->assertSame('01012345678', $ok['sender_wallet_or_phone']);
        $this->expectException(ValidationException::class);
        $input->information(Request::create('/', 'POST', ['method_information' => ['sender_wallet_or_phone' => '010123456789']]), $method);
    }
}
