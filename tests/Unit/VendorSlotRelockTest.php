<?php

namespace Tests\Unit;

use App\Services\VendorFulfillmentUnlockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VendorSlotRelockTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('orders', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('seller_id')->default(8); $t->string('seller_is')->default('seller'); $t->string('order_status')->default('pending'); $t->timestamps(); });
        (require base_path('database/migrations/2026_06_29_000004_create_seller_package_subscriptions_table.php'))->up();
        (require base_path('database/migrations/2026_10_14_000001_create_vendor_advertising_slots.php'))->up();
        (require base_path('database/migrations/2026_11_06_000001_create_vendor_fulfillment_requests.php'))->up();
        Schema::create('order_shipping_proofs', function (Blueprint $t) { $t->id(); });
        Schema::create('refund_requests', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('order_details_id')->nullable(); });
        (require base_path('database/migrations/2026_11_06_000003_complete_vendor_fulfillment_workflow.php'))->up();
        DB::table('orders')->insert([['id' => 1], ['id' => 2]]);
        foreach ([1 => 501, 2 => 502] as $order => $product) {
            DB::table('vendor_fulfillment_requests')->insert(['id' => $order, 'order_id' => $order, 'seller_id' => 8, 'portion' => 'outside_slot', 'status' => 'available',
                'vendor_amount' => 60, 'shipping_amount' => 50, 'forwarded_at' => now(), 'unlocked_at' => now(),
                'unlock_snapshot' => json_encode(['auto_unlock' => 'package_purchase', 'subscription_id' => 1]), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('vendor_fulfillment_request_items')->insert(['request_id' => $order, 'order_detail_id' => $order, 'product_id' => $product, 'created_at' => now()]);
            DB::table('vendor_fulfillment_events')->insert(['request_id' => $order, 'event_type' => 'unlocked', 'created_at' => now()]);
        }
    }

    public function test_slot_cannot_be_removed_while_an_unaccepted_request_uses_its_product(): void
    {
        Schema::create('sellers', fn (Blueprint $table) => $table->id());
        DB::table('sellers')->insert(['id' => 8]);
        DB::table('seller_package_subscriptions')->insert([
            'id' => 1, 'seller_id' => 8, 'status' => 'active', 'payment_status' => 'paid',
            'starts_at' => now()->subDay(), 'expires_at' => now()->addDay(),
        ]);
        DB::table('vendor_advertising_slots')->insert([
            'id' => 1, 'seller_id' => 8, 'seller_package_subscription_id' => 1, 'position' => 1,
            'product_id' => 501, 'starts_at' => now()->subDay(), 'expires_at' => now()->addDay(),
        ]);
        try {
            app(\App\Services\VendorAdvertisingSlotService::class)
                ->assign(\App\Models\Seller::findOrFail(8), 1, null);
            $this->fail('An unaccepted request lost its slot');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('open fulfillment request', $exception->getMessage());
        }
        $this->assertEquals(501, DB::table('vendor_advertising_slots')->where('id', 1)->value('product_id'));
        $this->assertSame(0, DB::table('vendor_advertising_slot_history')->count());
    }

    public function test_orders_opened_by_a_package_alone_close_until_the_product_is_in_a_slot(): void
    {
        $this->mock(\App\Services\VendorFulfillmentEligibilityService::class)
            ->shouldReceive('slotFor')->andReturnUsing(fn ($seller, $product) => $product === 502 ? 77 : null);

        app(VendorFulfillmentUnlockService::class)->relockOutsideSlots(8);

        $this->assertSame('locked', DB::table('vendor_fulfillment_requests')->where('id', 1)->value('status'));
        $this->assertNull(DB::table('vendor_fulfillment_requests')->where('id', 1)->value('unlocked_at'));
        $this->assertSame('available', DB::table('vendor_fulfillment_requests')->where('id', 2)->value('status'));
        $this->assertSame(['relocked', 'unlocked_old_rule'], DB::table('vendor_fulfillment_events')->where('request_id', 1)->orderBy('event_type')->pluck('event_type')->all());
    }

    public function test_accepted_or_progressed_orders_are_never_closed_again(): void
    {
        DB::table('vendor_fulfillment_requests')->where('id', 1)->update(['accepted_at' => now()]);
        DB::table('orders')->where('id', 2)->update(['order_status' => 'processing']);
        $this->mock(\App\Services\VendorFulfillmentEligibilityService::class)->shouldReceive('slotFor')->andReturn(null);

        app(VendorFulfillmentUnlockService::class)->relockOutsideSlots(8);

        $this->assertSame(['available', 'available'], DB::table('vendor_fulfillment_requests')->orderBy('id')->pluck('status')->all());
    }
}
