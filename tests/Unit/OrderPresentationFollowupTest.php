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
        $view = resource_path('themes/theme_sigma_care/theme-views/users-profile/account-order-details/_care-overview.blade.php');

        foreach (['ar' => ['طلب #52', 'تم رد جزء من المبلغ', '25.00 ج.م'], 'en' => ['Order #52', 'Partially refunded', '25.00 EGP']] as $locale => $expected) {
            app()->setLocale($locale);
            $html = view()->file($view, compact('order'))->render();
            foreach ($expected as $text) $this->assertStringContainsString($text, $html);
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
