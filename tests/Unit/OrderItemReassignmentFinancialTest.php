<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\OrderItemReassignmentService;
use App\Services\SellerOrderVisibilityService;
use App\Services\VendorProductWorkspaceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class OrderItemReassignmentFinancialTest extends TestCase
{
    private function table(string $name, array $columns): void
    {
        Schema::create($name, function (Blueprint $table) use ($columns) {
            $table->id();
            foreach ($columns as $column) $table->text($column)->nullable();
            $table->timestamps();
        });
    }

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        session()->put('local', 'en');
        $this->table('business_settings', ['type', 'value']);
        $this->table('translations', ['translationable_id', 'translationable_type', 'locale', 'key', 'value']);
        $this->table('reviews', ['product_id', 'delivery_man_id', 'status']);
        $this->table('orders', explode(' ', 'seller_id seller_is customer_id order_group_id order_status payment_status order_amount init_order_amount paid_amount shipping_cost shipping_customer_cost shipping_seller_cost shipping_seller_entitlement seller_shipping_allocation platform_shipping_margin admin_commission discount_amount refer_and_earn_discount extra_discount total_tax_amount commerce_flow_version commerce_flow_status commerce_flow_status_updated_at admin_order_review_status admin_order_reviewed_by admin_order_reviewed_at admin_order_review_note shipping_assignment_status shipping_decided_at shipping_decided_by sales_settlement_due_at shipping_settlement_due_at seller_shipping_response_status seller_shipping_response_due_at seller_shipping_response_at seller_shipping_rejection_reason seller_shipping_support_ticket_id shipment_reference third_party_delivery_tracking_id operational_blocked_by operational_block_reason transaction_ref verification_code checked edited_status customer_initial_payment_review_status'));
        $this->table('order_details', explode(' ', 'order_id seller_id product_id qty price tax tax_model discount product_details vendor_unit_price_snapshot vendor_content_revision delivery_status payment_status refund_request refund_started_at is_stock_decreased variant'));
        $this->table('order_work_items', explode(' ', 'order_id order_detail_id seller_id product_id status vendor_unit_price customer_total shipping_customer_cost shipping_vendor_cost vendor_net_amount expected_delivery_at vendor_payment_due_at sent_to_vendor_at vendor_response_due_at vendor_responded_at vendor_response assigned_by_admin_id'));
        $this->table('products', explode(' ', 'user_id name added_by product_type category_id brand_id current_stock status unit_price variation'));
        $this->table('shops', ['seller_id']);
        $this->table('refund_requests', ['order_id', 'order_details_id']);
        $this->table('seller_settlements', ['order_id']);
        $this->table('order_cancellation_settlements', ['order_id', 'operation_key', 'seller_id', 'canceled_by']);
        $this->table('order_vendor_pricings', explode(' ', 'order_id seller_id admin_id procurement_amount merchandise_sale snapshot approved_at'));
        $this->table('order_transactions', explode(' ', 'seller_id shop_id order_id order_amount seller_amount admin_commission received_by status delivery_charge tax customer_id seller_is delivered_by payment_method transaction_id'));
        $this->table('vendor_fulfillment_requests', explode(' ', 'order_id seller_id status vendor_amount shipping_amount decision_reason'));
        $this->table('vendor_fulfillment_request_items', explode(' ', 'request_id order_detail_id'));
        $this->table('vendor_fulfillment_events', explode(' ', 'request_id event_type metadata'));
        $this->table('order_work_item_events', explode(' ', 'work_item_id order_id order_detail_id actor_id actor_type event_key status_before status_after snapshot'));
        $this->table('notifications', explode(' ', 'sent_by sent_to seller_id title description notification_count status'));
        $this->table('storages', ['data_id', 'data_type']);
        (require base_path('database/migrations/2026_11_08_100000_create_order_reassignment_transfers.php'))->up();
        $workspace = Mockery::mock(VendorProductWorkspaceService::class);
        $workspace->shouldReceive('approvedPrice')->andReturn(['unit_price'=>35]);
        $this->app->instance(VendorProductWorkspaceService::class, $workspace);
        DB::table('orders')->insert(['id'=>1,'seller_id'=>10,'seller_is'=>'seller','customer_id'=>1,'order_group_id'=>55,
            'order_status'=>'confirmed','payment_status'=>'paid','order_amount'=>160,'init_order_amount'=>160,'paid_amount'=>160,
            'shipping_cost'=>20,'shipping_customer_cost'=>20,'shipping_seller_cost'=>10,'shipping_seller_entitlement'=>10,
            'seller_shipping_allocation'=>10,'platform_shipping_margin'=>10,'admin_commission'=>40,'discount_amount'=>0,
            'refer_and_earn_discount'=>0,'extra_discount'=>0,'total_tax_amount'=>0,'commerce_flow_status'=>'released_to_seller',
            'shipment_reference'=>'SHP-QA-ASSIGNED-NOT-SHIPPED']);
        DB::table('products')->insert([
            ['id'=>1,'user_id'=>10,'name'=>'Test product','added_by'=>'seller','product_type'=>'physical','category_id'=>1,'current_stock'=>9,'status'=>1,'unit_price'=>30],
            ['id'=>2,'user_id'=>10,'name'=>'Other product','added_by'=>'seller','product_type'=>'physical','category_id'=>1,'current_stock'=>9,'status'=>1,'unit_price'=>30],
            ['id'=>3,'user_id'=>20,'name'=>'Test product','added_by'=>'seller','product_type'=>'physical','category_id'=>1,'current_stock'=>9,'status'=>1,'unit_price'=>35],
        ]);
        DB::table('shops')->insert(['seller_id'=>20]);
        foreach ([1,2] as $i) {
            DB::table('order_details')->insert(['id'=>$i,'order_id'=>1,'seller_id'=>10,'product_id'=>$i,'qty'=>1,'price'=>70,
                'tax'=>0,'discount'=>0,'vendor_unit_price_snapshot'=>30,'product_details'=>'{}','delivery_status'=>'pending','is_stock_decreased'=>1]);
            DB::table('order_work_items')->insert(['id'=>$i,'order_id'=>1,'order_detail_id'=>$i,'seller_id'=>10,'product_id'=>$i,
                'status'=>'sent_to_vendor','vendor_unit_price'=>30,'customer_total'=>80,'shipping_customer_cost'=>10,
                'shipping_vendor_cost'=>5,'vendor_net_amount'=>35]);
        }
        DB::table('order_vendor_pricings')->insert(['order_id'=>1,'seller_id'=>10,'procurement_amount'=>60,'merchandise_sale'=>140,'snapshot'=>'{}']);
        DB::table('order_transactions')->insert(['order_id'=>1,'seller_id'=>10,'order_amount'=>160,'seller_amount'=>60,
            'admin_commission'=>80,'delivery_charge'=>20,'tax'=>0,'status'=>'hold']);
    }

    public function test_late_registered_line_keeps_original_response_deadline(): void
    {
        $sent = now()->subHours(30)->startOfSecond();
        DB::table('orders')->where('id', 1)->update(['admin_order_reviewed_at' => $sent]);
        DB::table('order_work_items')->where('id', 1)->delete();
        $item = app(\App\Services\OrderWorkItemService::class)->ensureForLine(\App\Models\OrderDetail::findOrFail(1));
        $this->assertSame($sent->format('Y-m-d H:i:s'), $item->sent_to_vendor_at->format('Y-m-d H:i:s'));
        $this->assertSame($sent->copy()->addHours(24)->format('Y-m-d H:i:s'), $item->vendor_response_due_at->format('Y-m-d H:i:s'));
        $this->assertTrue($item->vendor_response_due_at->isPast());
    }

    public function test_late_status_sync_does_not_restart_vendor_deadline(): void
    {
        $sent = now()->subHours(30)->startOfSecond();
        DB::table('orders')->where('id', 1)->update(['admin_order_reviewed_at'=>$sent]);
        DB::table('order_work_items')->where('id', 1)->update(['status'=>'awaiting_admin']);
        $service = app(\App\Services\OrderWorkItemService::class);
        $service->syncOrderStatus(Order::findOrFail(1));
        $item = \App\Models\OrderWorkItem::findOrFail(1);
        $this->assertSame($sent->copy()->addHours(24)->format('Y-m-d H:i:s'), $item->vendor_response_due_at->format('Y-m-d H:i:s'));
        $this->assertSame($sent->format('Y-m-d H:i:s'), $item->sent_to_vendor_at->format('Y-m-d H:i:s'));
        $service->syncOrderStatus(Order::findOrFail(1));
        $this->assertSame(1, $service->markOverdue());
        $this->assertSame('overdue', $item->fresh()->status);
        $this->assertSame('sent_to_vendor', \App\Models\OrderWorkItem::findOrFail(2)->status);
    }

    public function test_sync_preserves_existing_line_send_time_over_later_order_review(): void
    {
        $sent = now()->subHours(30)->startOfSecond();
        DB::table('orders')->where('id', 1)->update(['admin_order_reviewed_at'=>now()]);
        DB::table('order_work_items')->where('id', 1)->update(['status'=>'awaiting_admin','sent_to_vendor_at'=>$sent]);
        app(\App\Services\OrderWorkItemService::class)->syncOrderStatus(Order::findOrFail(1));
        $item = \App\Models\OrderWorkItem::findOrFail(1);
        $this->assertSame($sent->format('Y-m-d H:i:s'), $item->sent_to_vendor_at->format('Y-m-d H:i:s'));
        $this->assertSame($sent->copy()->addHours(24)->format('Y-m-d H:i:s'), $item->vendor_response_due_at->format('Y-m-d H:i:s'));
    }

    public function test_reassignment_requires_explicit_admin_identity_confirmation(): void
    {
        try {
            app(OrderItemReassignmentService::class)->transfer(1, 3, 7, 'Alternative vendor');
            $this->fail('Identity confirmation was not required');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('تأكيد الإدارة', $e->getMessage());
        }
        $this->assertSame(0, DB::table('order_reassignment_transfers')->count());
    }

    public function test_existing_refund_ledger_blocks_reassignment_without_moving_money(): void
    {
        $this->table('order_refund_ledgers', ['order_id', 'status']);
        DB::table('order_refund_ledgers')->insert(['order_id'=>1, 'status'=>'held']);
        try {
            app(OrderItemReassignmentService::class)->transfer(1, 3, 7, 'Alternative vendor', true);
            $this->fail('Expected the held refund to block transfer.');
        } catch (\DomainException $error) {
            $this->assertStringContainsString('مسار استرداد آخر', $error->getMessage());
        }
        $this->assertSame(0, DB::table('order_reassignment_transfers')->count());
        $this->assertEquals(160, Order::findOrFail(1)->paid_amount);
    }

    public function test_pre_release_choice_records_only_the_selected_vendor(): void
    {
        $service = Mockery::mock(OrderItemReassignmentService::class)->makePartial();
        $target = (new \App\Models\Product)->forceFill(['id'=>3, 'user_id'=>20, 'request_status'=>1]);
        $seller = (new \App\Models\Seller)->forceFill(['status'=>'approved']);
        $seller->setRelation('shop', (new \App\Models\Shop)->forceFill(['name'=>'Alternative shop']));
        $target->setRelation('seller', $seller);
        $service->shouldReceive('candidates')->once()->andReturn(collect([$target]));
        DB::table('orders')->where('id', 1)->update(['order_status'=>'pending', 'commerce_flow_status'=>'pending_admin_review']);
        DB::table('order_work_items')->where('id', 1)->update(['status'=>'awaiting_admin']);
        $order = $service->saveChoice(1, 3, 7, 'Alternative vendor', true);

        $this->assertSame(20, $service->savedChoices($order)->first()->snapshot['target_seller_id']);
        $this->assertEquals(10, $order->fresh()->seller_id);
        $this->assertEquals(160, $order->fresh()->paid_amount);
        $this->assertEquals(9, DB::table('products')->where('id', 3)->value('current_stock'));
        $this->assertSame(0, DB::table('order_reassignment_transfers')->count());
    }

    /** Owner report: the vendor received the dates from the settings, not the ones the admin typed. */
    public function test_the_dates_typed_by_the_admin_are_the_ones_the_vendor_receives(): void
    {
        $this->prepareSingleVendorRelease();
        $delivery = now()->addDays(3)->format('Y-m-d');
        $payout = now()->addDays(5)->format('Y-m-d');

        app(\App\Http\Controllers\Admin\Order\AdminOrderGateController::class)->completeCheckout(
            \Illuminate\Http\Request::create('/', 'POST', ['parts' => [1 => ['vendor_order_amount' => 60,
                'shipping_seller_entitlement' => 10, 'delivery_date' => $delivery, 'payout_date' => $payout]]]), 1);

        $this->assertSame([], session('errors')?->all() ?? []);
        $this->assertVendorReceives($delivery, $payout);
    }

    public function test_the_review_form_dates_reach_the_vendor(): void
    {
        $this->assertReviewFormDates(false);
    }

    public function test_per_product_dates_reach_the_vendor(): void
    {
        $this->assertReviewFormDates(true);
    }

    private function assertReviewFormDates(bool $custom): void
    {
        $this->prepareSingleVendorRelease();
        $delivery = now()->addDays(4)->format('Y-m-d');
        $payout = now()->addDays(9)->format('Y-m-d');
        $price = app(\App\Services\OrderVendorPricingService::class)->summary(Order::findOrFail(1), null, true)['lines'][0]['vendor_unit_price'];
        $line = ['vendor_unit_price' => $price, 'shipping_customer_cost' => 10, 'shipping_vendor_cost' => 5,
            'expected_delivery_at' => $delivery, 'vendor_payment_due_at' => $payout];
        // With per-product dates the two top fields still hold the prefilled values.
        $top = $custom ? now()->addDays(20)->format('Y-m-d') : null;
        $data = ['review_version' => app(\App\Services\AdminOrderGateService::class)->reviewVersion(Order::findOrFail(1)),
            'shipping_seller_entitlement' => 10, 'vendor_order_amount' => 60,
            'shipping_expected_delivery_date' => $top ?: $delivery, 'shipping_settlement_due_at' => $top ?: $payout,
            'items' => [1 => $line, 2 => $line]] + ($custom ? ['custom_line_dates' => 1] : []);

        app(\App\Http\Controllers\Admin\Order\AdminOrderGateController::class)
            ->approveAndRelease(\Illuminate\Http\Request::create('/', 'POST', $data), 1);

        $this->assertSame([], session('errors')?->all() ?? []);
        $this->assertVendorReceives($delivery, $payout);
    }

    private function prepareSingleVendorRelease(): void
    {
        $this->table('sellers', ['status']);
        $this->table('order_risk_investigations', ['order_id', 'status']);
        $this->table('order_insurances', ['order_id']);
        $this->table('seller_order_insurances', ['order_id']);
        $this->table('post_purchase_invoices', ['order_id']);
        $this->table('order_shipping_decisions', explode(' ', 'order_id admin_id previous_mode mode assignment_status customer_cost seller_cost seller_entitlement service_name tracking_number expected_delivery_date instructions note'));
        $this->table('order_admin_gate_decisions', ['order_id', 'admin_id', 'action', 'status_before', 'status_after', 'shipping_decision_id', 'note', 'snapshot']);
        $this->table('order_logistics_events', ['order_id', 'event_type', 'note', 'metadata']);
        Schema::table('products', fn (Blueprint $table) => $table->integer('request_status')->default(1));
        Schema::table('orders', function (Blueprint $table) {
            foreach (explode(' ', 'is_guest expected_delivery_date shipping_eta_to shipping_fulfillment_mode shipping_due_separated shipping_due_override_reason shipping_method_id delivery_service_name shipping_responsibility shipping_decision_note pickup_address_snapshot customer_address_snapshot shipping_responsible_party shipping_operational_status') as $column) {
                $table->text($column)->nullable();
            }
        });
        DB::table('sellers')->insert(['id' => 10, 'status' => 'approved']);
        // What checkout saved from the settings, before the admin chose anything.
        $fromSettings = now()->addDays(30)->format('Y-m-d H:i:s');
        DB::table('orders')->where('id', 1)->update(['order_status' => 'pending', 'commerce_flow_status' => 'pending_admin_review',
            'shipment_reference' => null, 'shipping_eta_to' => $fromSettings,
            'sales_settlement_due_at' => $fromSettings, 'shipping_settlement_due_at' => $fromSettings]);
        DB::table('order_work_items')->update(['status' => 'awaiting_admin']);
        DB::table('order_vendor_pricings')->delete();
        config(['vendor_order_eligibility.enabled' => false, 'order_commerce.features.vendor_subscription_order_gate' => false]);
        $sellerResponse = Mockery::mock(\App\Services\SellerShippingResponseService::class);
        $sellerResponse->shouldReceive('startResponseWindow')->once();
        $this->app->instance(\App\Services\SellerShippingResponseService::class, $sellerResponse);
    }

    private function assertVendorReceives(string $delivery, string $payout): void
    {
        $order = Order::findOrFail(1);
        $this->assertSame('approved', $order->admin_order_review_status);
        $shown = app(\App\Services\VendorOrderPresentationService::class)->order($order, false)['shipping_assignment'];
        $this->assertSame($delivery, $shown['expected_delivery_date']);
        $this->assertStringStartsWith($payout, $shown['sales_due_at']);
        $this->assertStringStartsWith($payout, $shown['shipping_due_at']);
        foreach (\App\Models\OrderWorkItem::where('order_id', 1)->get() as $item) {
            $this->assertSame($delivery, $item->expected_delivery_at->format('Y-m-d'));
            $this->assertSame($payout, $item->vendor_payment_due_at->format('Y-m-d'));
        }
    }

    public function test_approval_applies_the_saved_choice_and_releases_each_part_once(): void
    {
        $this->table('sellers', ['status']);
        $this->table('order_risk_investigations', ['order_id', 'status']);
        $this->table('order_insurances', ['order_id']);
        $this->table('seller_order_insurances', ['order_id']);
        $this->table('post_purchase_invoices', ['order_id']);
        $this->table('order_shipping_decisions', ['order_id', 'mode', 'assignment_status']);
        $this->table('order_admin_gate_decisions', ['order_id', 'admin_id', 'action', 'status_before', 'status_after', 'shipping_decision_id', 'note', 'snapshot']);
        Schema::table('products', fn (Blueprint $table) => $table->integer('request_status')->default(1));
        Schema::table('shops', fn (Blueprint $table) => $table->string('name')->default('Alternative shop'));
        DB::table('sellers')->insert([['id' => 10, 'status' => 'approved'], ['id' => 20, 'status' => 'approved']]);
        DB::table('orders')->where('id', 1)->update(['order_status' => 'pending',
            'commerce_flow_status' => 'pending_admin_review', 'shipment_reference' => null]);
        DB::table('order_work_items')->update(['status' => 'awaiting_admin']);
        DB::table('order_vendor_pricings')->delete();
        config(['vendor_order_eligibility.enabled' => false, 'order_commerce.features.vendor_subscription_order_gate' => false]);

        $shipping = Mockery::mock(\App\Services\OrderShippingDecisionService::class);
        $shipping->shouldReceive('assign')->twice()->andReturnUsing(function (Order $order) {
            $order->forceFill(['shipping_assignment_status' => 'assigned'])->save();
            return \App\Models\OrderShippingDecision::create(['order_id' => $order->id, 'mode' => 'seller_shipping', 'assignment_status' => 'assigned']);
        });
        $this->app->instance(\App\Services\OrderShippingDecisionService::class, $shipping);
        $promise = Mockery::mock(\App\Services\ShippingPromiseService::class);
        $promise->shouldReceive('updateSettlementDueDate')->twice()->andReturnUsing(fn (Order $order) => $order);
        $this->app->instance(\App\Services\ShippingPromiseService::class, $promise);
        $sellerResponse = Mockery::mock(\App\Services\SellerShippingResponseService::class);
        $sellerResponse->shouldReceive('startResponseWindow')->twice();
        $this->app->instance(\App\Services\SellerShippingResponseService::class, $sellerResponse);
        $reassignment = app(OrderItemReassignmentService::class);
        $order = $reassignment->saveChoice(1, 3, 7, 'Alternative vendor', true);
        $gate = app(\App\Services\AdminOrderGateService::class);
        $line = ['vendor_unit_price' => 35, 'shipping_customer_cost' => 10, 'shipping_vendor_cost' => 5,
            'expected_delivery_at' => now()->addDay(), 'vendor_payment_due_at' => now()->addWeek()];
        $data = ['review_version' => $gate->reviewVersion($order), 'shipping_seller_entitlement' => 10,
            'shipping_settlement_due_at' => now()->addWeek(), 'items' => [
                1 => $line + ['approved_line_procurement' => 38], 2 => $line + ['approved_line_procurement' => 31],
            ]];

        $decision = $gate->approveAndRelease($order, $data, 7);
        $this->assertSame($decision->id, $gate->approveAndRelease($order, $data, 7)->id);
        $target = Order::findOrFail(DB::table('order_details')->where('id', 1)->value('order_id'));
        $this->assertEquals(20, $target->seller_id);
        $this->assertSame('approved', $target->admin_order_review_status);
        $this->assertSame('approved', $order->fresh()->admin_order_review_status);
        $this->assertEquals(160, $order->fresh()->paid_amount + $target->paid_amount);
        $this->assertEquals(38, DB::table('order_transactions')->where('order_id', $target->id)->value('seller_amount'));
        $this->assertEquals(31, DB::table('order_transactions')->where('order_id', $order->id)->value('seller_amount'));
        $this->assertSame(1, DB::table('order_reassignment_transfers')->count());
        $this->assertSame(2, DB::table('order_admin_gate_decisions')->where('action', 'released_to_seller')->count());
    }

    public function test_transferred_line_restores_only_its_share_of_the_purchase_allowance_once(): void
    {
        config(['customer_purchase_packages.enforce_checkout_limit' => true]);
        $this->table('users', []);
        $this->table('customer_monthly_subscriptions', ['package_id', 'committed_allowance']);
        Schema::create('customer_monthly_limit_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('subscription_id');
            $table->decimal('amount', 24, 3);
            $table->decimal('restored_amount', 24, 3)->default(0);
            $table->timestamps();
        });
        $this->table('customer_monthly_limit_restorations', ['order_id', 'reference', 'amount']);
        DB::table('users')->insert(['id' => 1]);
        DB::table('customer_monthly_subscriptions')->insert(['id' => 1, 'package_id' => 1, 'committed_allowance' => 140]);
        DB::table('customer_monthly_limit_entries')->insert(['order_id' => 1, 'customer_id' => 1, 'subscription_id' => 1, 'amount' => 140]);

        $target = app(OrderItemReassignmentService::class)->transfer(1, 3, 7, 'Alternative vendor', true);
        $this->assertEquals(140, DB::table('customer_monthly_subscriptions')->value('committed_allowance'));
        $this->assertEquals(70, DB::table('customer_monthly_limit_entries')->where('order_id', 1)->value('amount'));
        $this->assertEquals(70, DB::table('customer_monthly_limit_entries')->where('order_id', $target->id)->value('amount'));
        $limits = app(\App\Services\CustomerPurchaseLimitService::class);
        $line = \App\Models\OrderDetail::findOrFail(1);
        $this->assertSame('restored', $limits->returnRefundedOrderDetailLimit($target, $line, 'test')['message']);
        $this->assertSame('already_restored', $limits->returnRefundedOrderDetailLimit($target, $line, 'test')['message']);
        $this->assertEquals(70, DB::table('customer_monthly_subscriptions')->value('committed_allowance'));
        $this->assertEquals(0, DB::table('customer_monthly_limit_entries')->where('order_id', 1)->value('restored_amount'));
    }

    public function test_admin_can_force_a_non_matching_hidden_low_stock_product(): void
    {
        // Product 4: another vendor, different name, hidden, zero stock: never a normal candidate.
        DB::table('products')->insert(['id'=>4,'user_id'=>20,'name'=>'Something else','added_by'=>'seller','product_type'=>'physical','category_id'=>9,'current_stock'=>0,'status'=>0,'unit_price'=>40]);
        $service = app(OrderItemReassignmentService::class);
        try {
            $service->transfer(1, 4, 7, 'Alternative vendor', true);
            $this->fail('A non-matching product must be refused without the admin override');
        } catch (\DomainException $e) {
            $this->assertSame(0, DB::table('order_reassignment_transfers')->count());
        }
        $replacement = $service->transfer(1, 4, 7, 'Alternative vendor (manual)', true, true);
        $this->assertSame(20, (int) $replacement->seller_id);
        $this->assertEquals(4, DB::table('order_details')->where('id', 1)->value('product_id'));
        $this->assertEquals(0, DB::table('products')->where('id', 4)->value('current_stock'), 'stock never goes below zero');
        $this->assertEquals(10, DB::table('products')->where('id', 1)->value('current_stock'), 'the original vendor gets the unit back');
        $this->assertSame('awaiting_admin', DB::table('order_work_items')->where('id', 1)->value('status'));
        $this->assertSame(1, DB::table('order_reassignment_transfers')->count());
        $this->assertEquals(160, DB::table('orders')->sum('paid_amount'), 'customer money is unchanged');
    }

    public function test_forced_move_still_refuses_a_company_product(): void
    {
        DB::table('products')->insert(['id'=>5,'user_id'=>1,'name'=>'House product','added_by'=>'admin','product_type'=>'physical','category_id'=>1,'current_stock'=>9,'status'=>1,'unit_price'=>40]);
        try {
            app(OrderItemReassignmentService::class)->transfer(1, 5, 7, 'Manual', true, true);
            $this->fail('A company product must still be refused');
        } catch (\DomainException $e) {
            $this->assertSame(0, DB::table('order_reassignment_transfers')->count());
        }
    }

    public function test_product_can_be_sent_back_to_the_same_vendor_without_touching_stock(): void
    {
        // After talking to the vendor, the admin re-sends the same product to it for a fresh review.
        DB::table('shops')->insert(['seller_id'=>10]);
        $replacement = app(OrderItemReassignmentService::class)->transfer(1, 1, 7, 'Re-send after a call', true, true);
        $this->assertSame(10, (int) $replacement->seller_id);
        $this->assertNotSame(1, (int) $replacement->id);
        $this->assertEquals(9, DB::table('products')->where('id', 1)->value('current_stock'), 'same product: stock unchanged');
        $this->assertSame('awaiting_admin', DB::table('order_work_items')->where('id', 1)->value('status'));
    }

    public function test_a_redirected_product_can_be_redirected_again(): void
    {
        $service = app(OrderItemReassignmentService::class);
        $first = $service->transfer(1, 3, 7, 'Alternative vendor', true);
        // The new part waits for the admin's review: its vendor amounts are empty, which must not block a second move.
        DB::table('products')->insert(['id'=>6,'user_id'=>30,'name'=>'Test product','added_by'=>'seller','product_type'=>'physical','category_id'=>1,'current_stock'=>9,'status'=>1,'unit_price'=>33]);
        DB::table('shops')->insert(['seller_id'=>30]);
        DB::table('order_work_items')->where('id', 1)->update(['status' => 'sent_to_vendor']);
        $second = $service->transfer(1, 6, 7, 'Second vendor', true, true);
        $this->assertSame(30, (int) $second->seller_id);
        $this->assertEquals(160, DB::table('orders')->sum('paid_amount'), 'the customer payment is preserved across both moves');
        $this->assertSame(2, DB::table('order_reassignment_transfers')->count());
        $this->assertNotSame((int) $first->id, (int) $second->id);
    }

    public function test_vendor_canceled_product_is_redirected_without_a_separate_fee_step(): void
    {
        // The vendor canceled product 1 before accepting (no fee): no settlement was confirmed beforehand.
        Schema::create('vendor_fulfillment_financial_reviews', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('request_id'); $t->unsignedBigInteger('order_id'); $t->string('status')->default('pending');
            $t->json('line_ids')->nullable(); $t->text('reason')->nullable(); $t->text('admin_note')->nullable(); $t->unsignedBigInteger('reviewed_by')->nullable(); $t->timestamp('reviewed_at')->nullable(); $t->timestamps();
        });
        Schema::drop('order_cancellation_settlements');
        (require base_path('database/migrations/2026_11_08_130000_create_order_cancellation_settlements.php'))->up();
        (require base_path('database/migrations/2026_11_06_000002_create_vendor_debt_ledger.php'))->up();
        Schema::table('vendor_fulfillment_requests', function (Blueprint $t) {
            foreach (['accepted_at', 'canceled_at', 'rejected_at'] as $column) $t->timestamp($column)->nullable();
            $t->unsignedBigInteger('penalty_charge_id')->nullable();
        });
        DB::table('order_work_items')->where('id', 1)->update(['status' => 'canceled']);
        DB::table('vendor_fulfillment_requests')->insert(['id' => 1, 'order_id' => 1, 'seller_id' => 10, 'status' => 'canceled', 'vendor_amount' => 30, 'shipping_amount' => 5, 'canceled_at' => now()]);
        DB::table('vendor_fulfillment_request_items')->insert(['request_id' => 1, 'order_detail_id' => 1]);
        DB::table('vendor_fulfillment_financial_reviews')->insert(['request_id' => 1, 'order_id' => 1, 'status' => 'pending', 'line_ids' => '[1]', 'reason' => 'vendor canceled']);
        DB::table('vendor_fulfillment_events')->insert(['request_id' => 1, 'event_type' => 'canceled', 'metadata' => json_encode(['actor' => 'seller'])]);
        $replacement = app(OrderItemReassignmentService::class)->transfer(1, 3, 7, 'Alternative vendor', true);
        $this->assertSame(20, (int) $replacement->seller_id);
        $this->assertSame(1, DB::table('order_cancellation_settlements')->where('operation_key', 'seller:1')->count(), 'the vendor cancellation was recorded on the way');
    }

    public function test_full_transfer_preserves_customer_payment_and_moves_only_one_seller_entitlement(): void
    {
        $replacement = app(OrderItemReassignmentService::class)->transfer(1, 3, 7, 'Alternative vendor', true);
        $source = Order::findOrFail(1);
        $this->assertEquals(80, $source->order_amount);
        $this->assertEquals(80, $replacement->order_amount);
        $this->assertEquals(160, $source->paid_amount + $replacement->paid_amount);
        $this->assertEquals(10, $source->shipping_cost);
        $this->assertEquals(10, $replacement->shipping_cost);
        $this->assertEquals(30, DB::table('order_vendor_pricings')->where('order_id', 1)->value('procurement_amount'));
        $this->assertEquals(30, DB::table('order_transactions')->where('order_id', 1)->value('seller_amount'));
        $this->assertEquals(0, DB::table('order_transactions')->where('order_id', $replacement->id)->value('seller_amount'));
        $this->assertEquals(160, DB::table('order_transactions')->sum('order_amount'));
        $this->assertEquals(20, DB::table('order_details')->where('id', 1)->value('seller_id'));
        $this->assertEquals(10, DB::table('order_details')->where('id', 2)->value('seller_id'));
        $this->assertSame('awaiting_admin', DB::table('order_work_items')->where('id', 1)->value('status'));
        $this->assertTrue(app(SellerOrderVisibilityService::class)->canSellerView($source));
        $this->assertFalse(app(SellerOrderVisibilityService::class)->canSellerView($replacement));
        $receipt = DB::table('order_reassignment_transfers')->first();
        $this->assertEquals(80, $receipt->customer_amount_transferred);
        $this->assertEquals(60, data_get(json_decode($receipt->before_snapshot, true), 'pricing.procurement_amount'));
        $this->assertEquals(30, data_get(json_decode($receipt->after_snapshot, true), 'source_pricing.procurement_amount'));
    }

    public function test_accepted_product_can_be_moved_without_canceling_another_product(): void
    {
        DB::table('order_work_items')->where('id', 1)->update(['status'=>'accepted']);
        DB::table('vendor_fulfillment_requests')->insert(['id'=>1,'order_id'=>1,'seller_id'=>10,
            'status'=>'accepted','vendor_amount'=>60,'shipping_amount'=>10]);
        DB::table('vendor_fulfillment_request_items')->insert([
            ['request_id'=>1,'order_detail_id'=>1], ['request_id'=>1,'order_detail_id'=>2],
        ]);
        $replacement = app(OrderItemReassignmentService::class)->transfer(1, 3, 7, 'Alternative vendor', true);
        $request = DB::table('vendor_fulfillment_requests')->where('id', 1)->first();
        $this->assertSame('accepted', $request->status);
        $this->assertEquals(30, $request->vendor_amount);
        $this->assertEquals(5, $request->shipping_amount);
        $this->assertSame([2], DB::table('vendor_fulfillment_request_items')->pluck('order_detail_id')->map(fn ($id)=>(int)$id)->all());
        $this->assertEquals(20, $replacement->seller_id);
        $this->assertSame('awaiting_admin', DB::table('order_work_items')->where('id', 1)->value('status'));
        $this->assertEquals(160, DB::table('order_transactions')->sum('order_amount'));
    }

    public function test_disbursed_transaction_rolls_back_the_entire_transfer(): void
    {
        DB::table('order_transactions')->update(['status'=>'disburse']);
        try {
            app(OrderItemReassignmentService::class)->transfer(1, 3, 7, 'Alternative vendor', true);
            $this->fail('A disbursed transaction must not be split.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('مرحلة الحجز', $e->getMessage());
        }
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertEquals(10, DB::table('order_details')->where('id', 1)->value('seller_id'));
        $this->assertEquals(160, DB::table('orders')->where('id', 1)->value('order_amount'));
        $this->assertEquals(9, DB::table('products')->where('id', 3)->value('current_stock'));
        $this->assertSame(0, DB::table('order_reassignment_transfers')->count());
    }

    public function test_incomplete_historical_allocation_blocks_transfer_without_changing_any_values(): void
    {
        DB::table('order_work_items')->where('id', 1)->update(['vendor_net_amount'=>null]);
        try {
            app(OrderItemReassignmentService::class)->transfer(1, 3, 7, 'Alternative vendor', true);
            $this->fail('A missing approved allocation must block reassignment.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('راجع جميع حصص الطلب', $e->getMessage());
        }
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertEquals(160, DB::table('order_transactions')->sum('order_amount'));
        $this->assertEquals(60, DB::table('order_vendor_pricings')->where('order_id', 1)->value('procurement_amount'));
        $this->assertEquals(10, DB::table('order_details')->where('id', 1)->value('seller_id'));
    }

    public function test_actual_tracking_still_blocks_reassignment(): void
    {
        DB::table('orders')->where('id',1)->update(['third_party_delivery_tracking_id'=>'carrier-tracking']);
        try {
            app(OrderItemReassignmentService::class)->transfer(1, 3, 7, 'Alternative vendor', true);
            $this->fail('A tracked shipment must not be moved.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('بدأت تسويتها أو تسليمها', $e->getMessage());
        }
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertEquals(10, DB::table('order_details')->where('id',1)->value('seller_id'));
    }
}
