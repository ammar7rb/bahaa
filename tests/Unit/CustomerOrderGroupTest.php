<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\PaymentReviewController;
use App\Http\Controllers\Customer\OrderCancellationRequestController;
use App\Models\Order;
use App\Services\CustomerOrderGroupService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerOrderGroupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $t) {
            $t->id(); $t->string('order_group_id')->nullable(); $t->unsignedBigInteger('customer_id'); $t->boolean('is_guest')->default(false);
            $t->unsignedBigInteger('seller_id')->default(1);
            $t->string('order_status')->default('pending'); $t->string('payment_status')->default('unpaid');
            $t->string('payment_method')->default('offline_payment'); $t->string('activation_status')->nullable();
            $t->string('customer_cancel_request_status')->nullable(); $t->decimal('order_amount', 12, 2)->default(0);
            $t->decimal('shipping_cost', 12, 2)->default(0); $t->string('admin_order_review_status')->nullable(); $t->date('expected_delivery_date')->nullable(); $t->date('shipping_eta_to')->nullable(); $t->timestamp('sales_settlement_due_at')->nullable(); $t->timestamp('shipping_settlement_due_at')->nullable(); $t->timestamps();
        });
        Schema::dropIfExists('support_tickets');
        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->string('subject')->nullable(); $t->text('description')->nullable();
            $t->string('type')->nullable(); $t->string('priority')->nullable(); $t->string('status')->nullable(); $t->text('attachment')->nullable(); $t->timestamps();
        });
        // One checkout with two vendors, a legacy order, and another customer's order in the same group id.
        DB::table('orders')->insert([
            ['id' => 100025, 'order_group_id' => 'G-1', 'customer_id' => 42, 'seller_id' => 7, 'order_amount' => 180, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 100026, 'order_group_id' => 'G-1', 'customer_id' => 42, 'seller_id' => 1, 'order_amount' => 130, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 100020, 'order_group_id' => 'def-order-group', 'customer_id' => 42, 'seller_id' => 1, 'order_amount' => 50, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 100030, 'order_group_id' => 'G-1', 'customer_id' => 99, 'seller_id' => 1, 'order_amount' => 10, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function orderGroups(): CustomerOrderGroupService { return app(CustomerOrderGroupService::class); }

    public function test_one_checkout_is_listed_as_one_order_with_all_products(): void
    {
        $page = $this->orderGroups()->paginate(Order::query()->where('customer_id', 42)->where('is_guest', 0), 42, 'desc', 10);

        $this->assertSame(2, $page->total());
        $first = $page->items()[0];
        $this->assertSame(100025, (int) $first->lead->id);
        $this->assertSame([100025, 100026], $first->orders->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(310.0, (float) $first->orders->sum('order_amount'));
        $this->assertSame([100020], $page->items()[1]->orders->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_siblings_never_cross_customers_or_legacy_groups(): void
    {
        $this->assertSame([100025, 100026], $this->orderGroups()->siblings(Order::findOrFail(100026))->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([100020], $this->orderGroups()->siblings(Order::findOrFail(100020))->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_group_status_is_the_least_advanced_active_part(): void
    {
        DB::table('orders')->where('id', 100025)->update(['order_status' => 'out_for_delivery']);
        DB::table('orders')->where('id', 100026)->update(['order_status' => 'processing']);
        $this->assertSame('processing', $this->orderGroups()->status($this->orderGroups()->siblings(Order::findOrFail(100025))));
        DB::table('orders')->where('id', 100026)->update(['order_status' => 'canceled']);
        $this->assertSame('out_for_delivery', $this->orderGroups()->status($this->orderGroups()->siblings(Order::findOrFail(100025))));
    }

    public function test_cancel_request_covers_the_whole_checkout_with_one_ticket(): void
    {
        $this->actingAs(new \App\Models\User(['id' => 42]), 'customer');
        auth('customer')->user()->id = 42;
        $request = Request::create('/customer/order/100026/cancellation', 'POST');
        app(OrderCancellationRequestController::class)->store($request, 100026);

        $this->assertSame(['pending', 'pending'], DB::table('orders')->whereIn('id', [100025, 100026])->orderBy('id')->pluck('customer_cancel_request_status')->all());
        $this->assertNull(DB::table('orders')->where('id', 100030)->value('customer_cancel_request_status'));
        $this->assertSame(1, DB::table('support_tickets')->count());
        $this->assertSame('إلغاء الطلب #100025', DB::table('support_tickets')->value('subject'));

        // A second click does not create another ticket.
        app(OrderCancellationRequestController::class)->store($request, 100026);
        $this->assertSame(1, DB::table('support_tickets')->count());
    }

    public function test_cancel_is_refused_when_nothing_can_be_canceled(): void
    {
        DB::table('orders')->whereIn('id', [100025, 100026])->update(['order_status' => 'delivered']);
        $this->actingAs(new \App\Models\User(['id' => 42]), 'customer');
        auth('customer')->user()->id = 42;
        $this->expectException(ValidationException::class);
        app(OrderCancellationRequestController::class)->store(Request::create('/x', 'POST'), 100025);
    }

    public function test_payment_review_decides_every_pending_part_of_the_checkout(): void
    {
        $method = new \ReflectionMethod(PaymentReviewController::class, 'reviewGroup');
        $controller = app(PaymentReviewController::class);

        $this->assertSame([100025, 100026], $method->invoke($controller, Order::findOrFail(100025))->pluck('id')->map(fn ($id) => (int) $id)->all());

        DB::table('orders')->where('id', 100025)->update(['payment_status' => 'paid']);
        $this->assertSame([100026], $method->invoke($controller, Order::findOrFail(100025))->pluck('id')->map(fn ($id) => (int) $id)->all());

        DB::table('orders')->where('id', 100026)->update(['payment_status' => 'paid']);
        $this->assertSame([100025], $method->invoke($controller, Order::findOrFail(100025))->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_api_presents_the_checkout_as_one_order(): void
    {
        $lead = Order::findOrFail(100025);
        DB::table('orders')->where('id', 100026)->update(['order_status' => 'confirmed']);
        DB::table('orders')->where('id', 100025)->update(['order_status' => 'processing']);
        $lead = Order::findOrFail(100025);
        $parts = $this->orderGroups()->siblings($lead)->map(fn (Order $o) => (int) $o->id === 100025 ? $lead : $o);
        $this->orderGroups()->presentAsOne($lead, $parts);

        $json = $lead->toArray();
        $this->assertSame(100025, (int) $json['id']);
        $this->assertSame([100025, 100026], $json['group_order_ids']);
        $this->assertSame(2, $json['shipment_count']);
        $this->assertSame(310.0, (float) $json['order_amount']);
        $this->assertSame('confirmed', $json['order_status']);
        // Response only: nothing was written back.
        $this->assertSame(180.0, (float) DB::table('orders')->where('id', 100025)->value('order_amount'));
    }

    public function test_admin_rejects_the_cancel_request_of_the_whole_order(): void
    {
        DB::table('orders')->whereIn('id', [100025, 100026])->update(['customer_cancel_request_status' => 'pending']);
        $this->mock(\App\Services\CustomerPaymentNotificationService::class)->shouldReceive('notify')->once();
        $controller = app(\App\Http\Controllers\Admin\Order\OrderController::class);
        $controller->rejectCancellation(Request::create('/', 'POST', ['reason' => 'تم الشحن بالفعل']), 100026);

        $this->assertSame(['rejected', 'rejected'], DB::table('orders')->whereIn('id', [100025, 100026])->orderBy('id')->pluck('customer_cancel_request_status')->all());
        $this->assertNull(DB::table('orders')->where('id', 100030)->value('customer_cancel_request_status'));
    }

    public function test_complete_checkout_sends_every_vendor_part_with_its_values(): void
    {
        DB::table('orders')->whereIn('id', [100025, 100026])->update(['payment_status' => 'paid', 'shipping_cost' => 60]);
        $this->mock(\App\Services\OrderVendorPricingService::class)->shouldReceive('summary')
            ->andReturn(['lines' => [['line_id' => 1, 'vendor_unit_price' => 10.0, 'selling_unit_price' => 10.0]], 'complete' => true]);
        $sent = [];
        $gate = $this->mock(\App\Services\AdminOrderGateService::class);
        $gate->shouldReceive('reviewVersion')->andReturn(str_repeat('a', 64));
        $gate->shouldReceive('approveAndRelease')->twice()->andReturnUsing(function ($order, $data) use (&$sent) {
            $sent[(int) $order->id] = $data;
            return new \App\Models\OrderAdminGateDecision();
        });
        $date = now()->addDays(3)->format('Y-m-d');
        $payout = now()->addDays(20)->format('Y-m-d');
        $request = Request::create('/', 'POST', ['parts' => [
            100025 => ['vendor_order_amount' => 50, 'shipping_seller_entitlement' => 40, 'delivery_date' => $date, 'payout_date' => $payout],
            100026 => ['vendor_order_amount' => 8, 'shipping_seller_entitlement' => 20, 'delivery_date' => $date, 'payout_date' => $payout],
            100030 => ['vendor_order_amount' => 1, 'shipping_seller_entitlement' => 1, 'delivery_date' => $date, 'payout_date' => $payout],
        ]]);
        app(\App\Http\Controllers\Admin\Order\AdminOrderGateController::class)->completeCheckout($request, 100026);

        $this->assertSame([100025, 100026], array_keys($sent));
        $this->assertSame(50.0, $sent[100025]['vendor_order_amount']);
        $this->assertSame(20.0, $sent[100026]['shipping_seller_entitlement']);
        $this->assertSame($date, $sent[100025]['shipping_expected_delivery_date']);
        $this->assertSame($date, $sent[100025]['items'][1]['expected_delivery_at']);
        $this->assertSame(40.0, $sent[100025]['items'][1]['shipping_vendor_cost']);
        // The payout date the admin confirmed reaches the vendor's sales settlement.
        $this->assertSame($payout, $sent[100025]['sales_settlement_due_at']);
        $this->assertSame($payout, $sent[100025]['items'][1]['vendor_payment_due_at']);
    }
}
