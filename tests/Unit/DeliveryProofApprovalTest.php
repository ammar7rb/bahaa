<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\OrderShippingProof;
use App\Models\Seller;
use App\Services\DeliveryProofApprovalService;
use App\Services\SellerSettlementService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Owner's rule (2026-11-27): the vendor's dues countdown starts when the administration approves the proof of delivery. */
class DeliveryProofApprovalTest extends TestCase
{
    private const TABLES = ['order_financial_events', 'notifications', 'business_settings', 'orders', 'seller_settlements',
        'seller_ledger_entries', 'seller_wallets', 'sellers', 'order_shipping_proofs'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES as $table) Schema::dropIfExists($table);
        Schema::create('sellers', function (Blueprint $t) { $t->id(); $t->timestamps(); });
        Schema::create('seller_wallets', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('seller_id'); $t->decimal('total_earning', 40, 20)->default(0);
            $t->decimal('pending_withdraw', 40, 20)->default(0); $t->decimal('withdrawn', 40, 20)->default(0); $t->timestamps();
        });
        Schema::create('seller_ledger_entries', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('seller_id'); $t->string('bucket'); $t->string('direction');
            $t->decimal('amount', 40, 20); $t->string('event_type'); $t->string('group_key');
            $t->char('idempotency_key', 64)->unique(); $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable(); $t->json('metadata')->nullable();
            $t->char('previous_hash', 64)->nullable(); $t->char('entry_hash', 64);
            $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps();
        });
        Schema::create('seller_settlements', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('seller_id'); $t->unsignedBigInteger('order_id')->unique();
            $t->decimal('amount', 40, 20); $t->string('status')->default('held');
            $t->timestamp('delivered_at'); $t->timestamp('dispute_until')->nullable(); $t->timestamp('due_at')->nullable();
            $t->timestamp('pre_due_notified_at')->nullable(); $t->timestamp('overdue_notified_at')->nullable(); $t->timestamp('released_at')->nullable();
            $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('reviewed_by_admin_id')->nullable();
            $t->text('review_note')->nullable(); $t->json('metadata')->nullable(); $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('seller_id')->nullable(); $t->string('seller_is')->nullable();
            $t->timestamp('sales_settlement_due_at')->nullable(); $t->timestamps();
        });
        Schema::create('business_settings', function (Blueprint $t) { $t->id(); $t->string('type')->unique(); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id(); $t->string('sent_by')->nullable(); $t->string('sent_to')->nullable(); $t->unsignedBigInteger('seller_id')->nullable();
            $t->string('title')->nullable(); $t->text('description')->nullable(); $t->integer('notification_count')->default(0);
            $t->string('image')->nullable(); $t->boolean('status')->default(true); $t->string('customer_event_key')->nullable()->unique(); $t->timestamps();
        });
        Schema::create('order_shipping_proofs', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('order_id'); $t->unsignedBigInteger('seller_id'); $t->string('shipping_status');
            $t->string('file_path')->nullable(); $t->string('disk')->nullable(); $t->string('original_name')->nullable(); $t->string('mime_type')->nullable();
            $t->string('sha256')->nullable(); $t->text('note')->nullable(); $t->string('review_status')->default('pending');
            $t->unsignedBigInteger('reviewed_by_admin_id')->nullable(); $t->timestamp('reviewed_at')->nullable(); $t->text('review_note')->nullable();
            $t->unsignedBigInteger('fulfillment_request_id')->nullable(); $t->timestamps();
        });
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        foreach (self::TABLES as $table) Schema::dropIfExists($table);
        parent::tearDown();
    }

    private function deliveredWithProof(): array
    {
        $seller = Seller::create();
        $order = Order::create(['seller_id' => $seller->id, 'seller_is' => 'seller']);
        $proof = OrderShippingProof::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'shipping_status' => 'delivered',
            'file_path' => 'p.png', 'disk' => 'local', 'mime_type' => 'image/png', 'review_status' => 'pending']);
        $settlement = app(SellerSettlementService::class)->holdDeliveredOrder($order, 80);
        return [$order, $proof, $settlement];
    }

    public function test_dues_wait_without_a_date_until_the_proof_is_approved_then_count_from_the_approval(): void
    {
        Carbon::setTestNow('2026-11-26 10:00:00');
        [$order, $proof, $settlement] = $this->deliveredWithProof();
        $this->assertNull($settlement->due_at);
        $this->assertTrue(data_get($settlement->metadata, 'awaiting_delivery_proof'));
        $this->assertSame(0, app(SellerSettlementService::class)->releaseDue(now()->addYear()), 'nothing is released before approval');

        $service = app(DeliveryProofApprovalService::class);
        $service->notifyAdministration($proof);
        $service->notifyAdministration($proof);
        $this->assertSame(1, DB::table('notifications')->where('sent_to', 'admin')->count(), 'one admin alert per proof');

        Carbon::setTestNow('2026-11-30 09:00:00');
        $proof->forceFill(['review_status' => 'approved'])->save();
        $service->reviewed($proof->refresh());

        $settlement->refresh();
        $expected = app(SellerSettlementService::class)->calculateDueAt(Carbon::parse('2026-11-30 09:00:00'));
        $this->assertSame($expected->toDateString(), $settlement->due_at->copy()->setTimezone($expected->timezone)->toDateString());
        $this->assertFalse(data_get($settlement->metadata, 'awaiting_delivery_proof'));
        $this->assertNotNull($order->fresh()->sales_settlement_due_at);
        $this->assertSame(1, DB::table('notifications')->where('sent_to', 'seller')->where('title', 'إثبات التسليم')->count());
    }

    public function test_a_rejected_proof_keeps_the_dues_waiting_and_tells_the_vendor_why(): void
    {
        [, $proof, $settlement] = $this->deliveredWithProof();
        $proof->forceFill(['review_status' => 'rejected', 'review_note' => 'الصورة مش واضحة'])->save();
        app(DeliveryProofApprovalService::class)->reviewed($proof->refresh());

        $this->assertNull($settlement->fresh()->due_at);
        $this->assertStringContainsString('الصورة مش واضحة', (string) DB::table('notifications')->where('sent_to', 'seller')->where('title', 'إثبات التسليم')->value('description'));
    }

    public function test_an_order_without_a_proof_keeps_the_usual_countdown(): void
    {
        $seller = Seller::create();
        $order = Order::create(['seller_id' => $seller->id, 'seller_is' => 'seller']);
        $settlement = app(SellerSettlementService::class)->holdDeliveredOrder($order, 40);
        $this->assertNotNull($settlement->due_at);
        $this->assertNull(data_get($settlement->metadata, 'awaiting_delivery_proof'));
    }
}
