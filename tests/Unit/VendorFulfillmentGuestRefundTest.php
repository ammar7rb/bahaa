<?php

namespace Tests\Unit;

use App\Events\RefundEvent;
use App\Listeners\RefundListener;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\WalletTransaction;
use App\Services\CustomerPurchaseLimitService;
use App\Services\PostPaymentRefundService;
use App\Services\VendorFulfillmentRefundService;
use DomainException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class VendorFulfillmentGuestRefundTest extends TestCase
{
    public function test_guest_refund_requires_manual_reference_and_never_moves_a_matching_users_wallet(): void
    {
        $this->createRefundFixtures();
        Event::fake([RefundEvent::class]);
        $service = app(VendorFulfillmentRefundService::class);
        $amounts = [21 => 25.0];

        $this->assertRejected(fn () => $service->refundNow(31, $amounts, 'purchase_wallet', null, 'Vendor canceled', 9), 'الرد يدوي فقط');
        $this->assertRejected(fn () => $service->refundNow(31, $amounts, 'manual', ' ', 'Vendor canceled', 9), 'مرجع التحويل');
        $this->assertDatabaseCount('refund_requests', 0);
        $this->assertDatabaseCount('refund_transactions', 0);

        $refund = $service->prepare(31, 21, 25, 9, 'Vendor canceled');
        $this->assertSame(0, $refund->customer_id);
        $refund->update(['customer_id' => 7]); // A pending record created before this fix.
        foreach (['purchase_wallet', 'customer_wallet'] as $method) {
            $this->assertRejected(fn () => $service->process($refund->id, [
                'refund_status' => 'refunded', 'payment_method' => $method, 'payment_info' => 'TEST-REF',
            ], 9), 'الرد يدوي فقط');
        }
        $this->assertRejected(fn () => $service->process($refund->id, [
            'refund_status' => 'refunded', 'payment_method' => 'manual', 'payment_info' => ' ',
        ], 9), 'مرجع');
        $this->assertSame('pending', $refund->fresh()->status);
        $this->assertDatabaseCount('refund_transactions', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseHas('users', ['id' => 7, 'wallet_balance' => 140]);

        [$completed] = $service->refundNow(31, $amounts, 'manual', 'TEST-ORIGINAL-SENDER', 'Vendor canceled', 9);
        $this->assertSame('refunded', $completed->status);
        $this->assertSame('TEST-ORIGINAL-SENDER', $completed->payment_info);
        $this->assertSame(0, $completed->customer_id);
        $this->assertRejected(fn () => $service->process($completed->id, [
            'refund_status' => 'refunded', 'payment_method' => 'manual', 'payment_info' => ' ',
        ], 9), 'مرجع');
        $service->refundNow(31, $amounts, 'manual', 'TEST-ORIGINAL-SENDER', 'Vendor canceled', 9);
        $this->assertDatabaseCount('refund_transactions', 1);
        $this->assertDatabaseHas('refund_transactions', [
            'refund_id' => $completed->id, 'payment_method' => 'manual', 'payment_receiver_id' => null,
        ]);
        $this->assertSame(0, WalletTransaction::count());
        $this->assertDatabaseHas('users', ['id' => 7, 'wallet_balance' => 140]);
    }

    public function test_guest_refund_listener_notifies_only_the_seller(): void
    {
        $order = new Order(['is_guest' => true, 'seller_is' => 'seller', 'customer_id' => 7]);
        $listener = Mockery::mock(RefundListener::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $listener->shouldReceive('sendOrderNotification')->once()
            ->with('order_refunded_message', 'seller', $order, Mockery::type('array'));

        $listener->handle(new RefundEvent('refunded', $order, new RefundRequest(), null));
    }

    public function test_stock_out_refunds_block_guests_and_refunded_lines(): void
    {
        $this->createRefundFixtures();
        Event::fake([RefundEvent::class]);
        $stockOut = app(PostPaymentRefundService::class);
        $order = Order::findOrFail(11);
        $this->assertRejected(fn () => $stockOut->refundStockOut($order, 25, 0, 9, 'Stock out', now()), 'يدوي فقط');

        DB::table('orders')->where('id', 11)->update(['is_guest' => false]);
        $this->mock(CustomerPurchaseLimitService::class)->shouldReceive('returnRefundedOrderDetailLimit')->once()->andReturn([]);
        app(VendorFulfillmentRefundService::class)->refundNow(31, [21 => 25], 'manual', 'TEST-LINE', 'Vendor canceled', 9);
        $this->assertRejected(fn () => $stockOut->refundStockOut($order->fresh(), 25, 0, 9, 'Stock out', now()), 'يوجد رد قائم');
        $this->assertDatabaseCount('refund_transactions', 1);
        $this->assertDatabaseCount('wallet_transactions', 0);
    }

    public function test_line_refund_is_blocked_when_a_whole_order_refund_is_already_scheduled(): void
    {
        $this->createRefundFixtures();
        Schema::create('order_insurances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('purchase_refund_status');
        });
        DB::table('order_insurances')->insert(['order_id' => 11, 'purchase_refund_status' => 'scheduled']);

        $this->assertRejected(fn () => app(VendorFulfillmentRefundService::class)
            ->refundNow(31, [21 => 25], 'manual', 'TEST-LINE', 'Vendor canceled', 9), 'مسار استرداد');
        $this->assertDatabaseCount('refund_requests', 0);
        $this->assertDatabaseCount('refund_transactions', 0);
    }

    private function assertRejected(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('Expected refund to be rejected.');
        } catch (DomainException $error) {
            $this->assertStringContainsString($message, $error->getMessage());
        }
    }

    private function createRefundFixtures(): void
    {
        require_once database_path('migrations/2022_02_14_114359_create_refund_requests_table.php');
        require_once database_path('migrations/2022_02_15_121410_create_refund_transactions_table.php');
        require_once database_path('migrations/2022_02_24_103827_create_refund_statuses_table.php');
        require_once database_path('migrations/2022_05_12_104247_create_wallet_transactions_table.php');
        (new \CreateRefundRequestsTable())->up();
        (new \CreateRefundTransactionsTable())->up();
        (new \CreateRefundStatusesTable())->up();
        (new \CreateWalletTransactionsTable())->up();
        Schema::table('refund_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('fulfillment_request_id')->nullable();
            $table->string('change_by')->nullable();
            $table->text('payment_info')->nullable();
            $table->text('approved_note')->nullable();
        });
        Schema::table('refund_transactions', fn (Blueprint $table) => $table->unsignedBigInteger('refund_id')->nullable());
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->decimal('wallet_balance', 12, 2);
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->boolean('is_guest');
            $table->string('payment_status');
            $table->string('order_status');
            $table->decimal('order_amount', 12, 2);
        });
        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('price', 12, 2);
            $table->unsignedInteger('qty');
            $table->unsignedInteger('refund_request')->default(0);
            $table->timestamps();
        });
        Schema::create('storages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('data_id');
            $table->string('data_type');
        });
        Schema::create('vendor_fulfillment_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('status');
        });
        Schema::create('vendor_fulfillment_request_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('order_detail_id');
        });
        Schema::create('vendor_fulfillment_financial_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
        });

        DB::table('users')->insert(['id' => 7, 'wallet_balance' => 140]);
        DB::table('orders')->insert(['id' => 11, 'customer_id' => 7, 'is_guest' => true, 'order_status' => 'canceled', 'payment_status' => 'paid', 'order_amount' => 25]);
        DB::table('order_details')->insert(['id' => 21, 'order_id' => 11, 'product_id' => 5, 'price' => 25, 'qty' => 1]);
        DB::table('vendor_fulfillment_requests')->insert(['id' => 31, 'order_id' => 11, 'status' => 'canceled']);
        DB::table('vendor_fulfillment_request_items')->insert(['request_id' => 31, 'order_detail_id' => 21]);
    }
}
