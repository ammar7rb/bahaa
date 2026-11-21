<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\Order\ShippingOperationsController;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Services\OrderPaymentSummaryService;
use App\Services\OrderTimelineService;
use App\Services\SellerSettlementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderPresentationFollowupTest extends TestCase
{
    public function test_product_review_template_contains_no_uncompiled_control_directives(): void
    {
        $compiled = app('blade.compiler')->compileString(file_get_contents(resource_path('views/admin-views/product/view.blade.php')));
        $this->assertStringNotContainsString('<?php($productApproved', $compiled);
        $this->assertStringNotContainsString('@if($productApproved)', $compiled);
        $this->assertStringContainsString('<?php if($productApproved): ?>', $compiled);
    }

    public function test_payment_display_localizes_currency_status_methods_and_hides_internal_snapshots(): void
    {
        app()->setLocale('ar');
        $this->assertSame('90.00 ج.م', formatOrderMoney('90.000'));
        $this->assertSame('محفظة إلكترونية', translatePaymentText('Electronic Wallet'));
        $this->assertSame('تم رد المبلغ', orderUiLabel('states', 'refunded'));
        $this->assertSame(['submitted_amount' => '90.000'], orderPaymentDisplayFields([
            'recipient_method_snapshot' => ['sender_wallet_or_phone' => 'internal'], 'retry_history' => '["internal"]',
            'submitted_amount' => '90.000', 'payment_proof' => ['image_name' => 'hidden.webp'],
        ]));

        $notice = new Notification(['title' => 'Order settlement update', 'description' => 'Seller earning is pending during the dispute hold period.']);
        SellerSettlementService::localizeNotice($notice, 'ar');
        $this->assertSame('تحديث تسوية الطلب', $notice->title);
        $this->assertStringContainsString('تاريخ الاستحقاق', $notice->description);

        app()->setLocale('en');
        $this->assertSame('90.00 EGP', formatOrderMoney(90));
        $this->assertSame('Refunded', orderUiLabel('states', 'refunded'));
    }

    public function test_refunded_payment_summary_distinguishes_partial_and_full_refunds(): void
    {
        $order = new Order(['id' => 5, 'payment_status' => 'paid', 'order_amount' => 100]);
        $line = new OrderDetail();
        $refund = new RefundRequest(['status' => 'refunded', 'amount' => 25]);
        $order->setRelation('details', collect([$line->setRelation('refundRequest', collect([$refund]))]));
        $service = app(OrderPaymentSummaryService::class);
        $this->assertEquals(['status' => 'partially_refunded', 'refunded_amount' => 25, 'refund_pending' => false], $service->forCustomerDetails($order));
        $refund->amount = 100;
        $this->assertEquals(['status' => 'refunded', 'refunded_amount' => 100, 'refund_pending' => false], $service->forCustomerDetails($order));
        $this->assertSame('paid', $order->payment_status);
        $refund->status = 'approved';
        $this->assertEquals(['status' => 'paid', 'refunded_amount' => 0, 'refund_pending' => true], $service->forCustomerDetails($order));
    }

    public function test_care_overview_renders_payment_and_refunds_in_both_locales(): void
    {
        $order = (new Order())->forceFill([
            'id' => 52, 'payment_status' => 'paid', 'payment_method' => 'offline_payment',
            'order_status' => 'canceled', 'order_amount' => 100, 'created_at' => now(),
        ]);
        $line = new OrderDetail();
        $line->setRelation('refundRequest', collect([new RefundRequest(['status' => 'refunded', 'amount' => 25])]));
        $order->setRelation('details', collect([$line]));
        $order->setRelation('offlinePayments', null);
        $view = resource_path('themes/theme_sigma_care/theme-views/users-profile/account-order-details/_care-overview.blade.php');

        foreach (['ar' => ['طلب #52', 'تم رد جزء من المبلغ', '25.00 ج.م'], 'en' => ['Order #52', 'Partially refunded', '25.00 EGP']] as $locale => $expected) {
            app()->setLocale($locale);
            $html = view()->file($view, compact('order'))->render();
            foreach ($expected as $text) $this->assertStringContainsString($text, $html);
        }
    }

    public function test_customer_payment_panel_shows_selected_method_and_receipt_without_raw_data(): void
    {
        app()->setLocale('ar');
        $order = (new Order())->forceFill(['id' => 52, 'payment_method' => 'offline_payment']);
        $info = ['recipient_method_snapshot' => ['channel' => 'instapay', 'fields' => ['internal-account']],
            'order_total' => '290.000', 'payment_proof' => ['image_name' => 'test-file.webp', 'storage' => 'public']];
        $order->setRelation('offlinePayments', new \App\Models\OfflinePayments(['payment_info' => $info]));
        $view = resource_path('themes/theme_aster/theme-views/users-profile/account-order-details/_payment-verification.blade.php');
        $html = view()->file($view, compact('order'))->render();
        $this->assertStringContainsString('إنستا باي', $html);
        $this->assertStringContainsString('290.00 ج.م', $html);
        $this->assertStringContainsString('/customer/orders/52/payment-proof', $html);
        $this->assertStringNotContainsString('internal-account', $html);
        $this->assertStringNotContainsString('test-file.webp', $html);
        $order->payment_method = 'pay_by_wallet';
        $this->assertSame('رصيد المشتريات', customerOrderPaymentMethod($order));
        $this->assertNull(customerOrderPaymentProof(['payment_proof' => ['image_name' => '../not-a-receipt.webp']]));
    }

    public function test_receipt_is_returned_only_for_its_registered_owner(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id(); $table->integer('customer_id'); $table->boolean('is_guest');
        });
        Schema::create('offline_payments', function (Blueprint $table) {
            $table->id(); $table->integer('order_id'); $table->text('payment_info');
        });
        $customer = new \App\Models\User();
        $customer->id = 15;
        auth('customer')->setUser($customer);
        DB::table('orders')->insert([['id' => 71, 'customer_id' => 15, 'is_guest' => 0],
            ['id' => 72, 'customer_id' => 16, 'is_guest' => 0], ['id' => 73, 'customer_id' => 15, 'is_guest' => 1]]);
        DB::table('offline_payments')->insert(['order_id' => 71, 'payment_info' => json_encode([
            'payment_proof' => ['image_name' => 'receipt.png', 'storage' => 'public'],
        ])]);
        \Illuminate\Support\Facades\Storage::fake('public');
        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jx2kAAAAASUVORK5CYII=');
        \Illuminate\Support\Facades\Storage::disk('public')->put('offline-payment/order-proof/receipt.png', $image);
        $controller = app(\App\Http\Controllers\Customer\OrderPaymentRetryController::class);
        $receipt = $controller->customerProof(71);
        $this->assertSame($image, $receipt->getContent());
        $this->assertStringContainsString('no-store', $receipt->headers->get('Cache-Control'));
        foreach ([72, 73] as $orderId) {
            try {
                $controller->customerProof($orderId);
                $this->fail('Receipt access must require the registered owner.');
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_order_tracking_uses_only_current_vendor_events_for_each_portion(): void
    {
        Schema::create('vendor_fulfillment_requests', function (Blueprint $table) {
            $table->id(); $table->integer('order_id'); $table->integer('seller_id'); $table->string('status');
        });
        Schema::create('vendor_fulfillment_events', function (Blueprint $table) {
            $table->id(); $table->integer('request_id'); $table->string('event_type'); $table->json('metadata'); $table->timestamp('created_at')->nullable();
        });
        DB::table('vendor_fulfillment_requests')->insert([['id' => 1, 'order_id' => 52, 'seller_id' => 8, 'status' => 'shipping'],
            ['id' => 2, 'order_id' => 52, 'seller_id' => 8, 'status' => 'available']]);
        foreach ([['seller', 8, 'preparing'], ['admin', 8, 'shipping'], ['seller', 9, 'delivered']] as [$actor, $id, $event]) {
            DB::table('vendor_fulfillment_events')->insert(['request_id' => 1, 'event_type' => $event,
                'metadata' => json_encode(['actor' => $actor, 'actor_id' => $id])]);
        }
        $order = (new Order())->forceFill(['id' => 52, 'seller_is' => 'seller', 'seller_id' => 8, 'order_status' => 'out_for_delivery']);
        $portions = app(\App\Services\CustomerVendorTrackingService::class)->forOrder($order);
        $this->assertSame('preparing', $portions[0]['stage']);
        // Before the vendor's first update the customer sees "under review".
        $this->assertSame('review', $portions[1]['stage']);
        $this->assertFalse(collect($portions[0]['steps'])->firstWhere('stage', 'shipping')['done']);
    }

    public function test_vendor_login_requires_a_complete_egyptian_phone_or_a_valid_email(): void
    {
        $rules = (new \App\Http\Requests\Vendor\LoginRequest())->rules();
        foreach (['01012345678' => true, '٠١٠١٢٣٤٥٦٧٨' => true, 'vendor@example.test' => true,
            '010123456789' => false, '0101234' => false] as $identity => $accepted) {
            $this->assertSame($accepted, validator(['email' => $identity, 'password' => 'test-password'], $rules)->passes());
        }
    }

    public function test_shipping_timeline_keeps_state_changes_and_merges_tracking_updates(): void
    {
        $events = collect([
            (object) ['id' => 1, 'created_at' => '2026-11-20 10:00:00', 'shipping_status' => 'assigned', 'responsible_party' => 'seller', 'tracking_number' => null, 'note' => 'Assignment'],
            (object) ['id' => 2, 'created_at' => '2026-11-20 10:00:00', 'shipping_status' => 'assigned', 'responsible_party' => null, 'tracking_number' => 'TEST1', 'note' => null],
            (object) ['id' => 3, 'created_at' => '2026-11-20 10:00:01', 'shipping_status' => 'preparing', 'responsible_party' => 'seller', 'tracking_number' => 'TEST1', 'note' => null],
            (object) ['id' => 4, 'created_at' => '2026-11-20 10:00:01', 'shipping_status' => 'preparing', 'responsible_party' => null, 'tracking_number' => null, 'note' => 'Preparing'],
        ]);
        $rows = app(OrderTimelineService::class)->shippingChanges($events);
        $this->assertSame(['preparing', 'assigned'], array_map(fn ($row) => $row['event']->shipping_status, $rows));
        $this->assertSame(['TEST1'], $rows[1]['tracks']);
        $this->assertSame(['Preparing'], $rows[0]['notes']);
    }

    public function test_post_payment_refunds_shows_completed_vendor_cancellations_without_guessing_guest_identity(): void
    {
        Schema::create('order_refund_ledgers', function (Blueprint $table) {
            $table->id();
            foreach (['order_id', 'customer_id', 'admin_id'] as $column) $table->integer($column)->nullable();
            foreach (['purchase_amount', 'insurance_amount'] as $column) $table->decimal($column)->default(0);
            foreach (['status', 'idempotency_key', 'admin_note'] as $column) $table->string($column)->nullable();
            $table->timestamp('purchase_available_at')->nullable();
            $table->timestamp('insurance_available_at')->nullable();
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id(); $table->integer('customer_id'); $table->boolean('is_guest');
            $table->decimal('order_amount'); $table->string('order_status');
        });
        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id(); $table->integer('order_id'); $table->integer('fulfillment_request_id');
            $table->decimal('amount'); $table->string('status'); $table->string('payment_info')->nullable();
            $table->string('approved_note')->nullable(); $table->timestamps();
        });
        Schema::create('refund_transactions', function (Blueprint $table) {
            $table->id(); $table->integer('refund_id'); $table->integer('payer_id')->nullable(); $table->string('payment_method');
        });
        DB::table('orders')->insert(['id'=>1, 'customer_id'=>7, 'is_guest'=>1, 'order_status'=>'canceled', 'order_amount'=>100]);
        DB::table('refund_requests')->insert(['id'=>5, 'order_id'=>1, 'fulfillment_request_id'=>4, 'amount'=>90, 'status'=>'refunded', 'updated_at'=>now()]);
        DB::table('refund_transactions')->insert(['refund_id'=>5, 'payment_method'=>'manual']);
        $request = Request::create('/', 'GET', ['status'=>'refunded']);
        $data = app(ShippingOperationsController::class)->refunds($request)->getData();

        $this->assertSame(1, $data['summary']['count']);
        $this->assertSame(90.0, $data['summary']['purchase_amount']);
        $this->assertSame('manual', $data['refunds']->first()->refund_method);
        $this->assertNull($data['refunds']->first()->customer_id);
    }
}
