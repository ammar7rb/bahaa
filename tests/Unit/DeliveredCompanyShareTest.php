<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\OrderVendorPricing;
use App\Models\Seller;
use App\Models\SellerSettlement;
use App\Services\SellerCommissionService;
use App\Services\SellerLedgerService;
use App\Services\SellerSettlementService;
use Illuminate\Support\Facades\Schema;

/** The company rate comes off the vendor's goods amount only after delivery; shipping is never reduced. */
class DeliveredCompanyShareTest extends SellerSettlementServiceTest
{
    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_10_23_010000_create_order_vendor_pricings.php'))->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('order_vendor_pricings');
        parent::tearDown();
    }

    public function test_frozen_rate_is_deducted_from_goods_and_the_net_is_held(): void
    {
        $seller = Seller::create();
        $order = Order::create(['seller_id' => $seller->id, 'seller_is' => 'seller']);
        OrderVendorPricing::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'admin_id' => 1, 'procurement_amount' => 200,
            'merchandise_sale' => 260, 'snapshot' => ['company_commission_rate' => 10], 'approved_at' => now()]);

        $split = app(SellerCommissionService::class)->deliveredSplit($order, 200, 30);
        $this->assertSame([230.0, 10.0, 20.0, 210.0], [$split['gross'], $split['rate'], $split['commission'], $split['net']]);

        $settlement = app(SellerSettlementService::class)->holdDeliveredOrder($order, $split['net'], null, $split);
        $this->assertEquals(210, $settlement->amount);
        $this->assertEquals(20, SellerSettlement::find($settlement->id)->metadata['commission_breakdown']['commission']);
        $this->assertSame(210.0, app(SellerLedgerService::class)->summary($seller->id)['pending']);
    }

    public function test_no_rate_means_the_full_amount(): void
    {
        $order = Order::create(['seller_id' => Seller::create()->id, 'seller_is' => 'seller']);
        OrderVendorPricing::create(['order_id' => $order->id, 'seller_id' => $order->seller_id, 'admin_id' => 1, 'procurement_amount' => 51,
            'merchandise_sale' => 90, 'snapshot' => [], 'approved_at' => now()]);
        $split = app(SellerCommissionService::class)->deliveredSplit($order, 51, 0);
        $this->assertSame(0.0, $split['commission']);
        $this->assertSame(51.0, $split['net']);
    }
}
