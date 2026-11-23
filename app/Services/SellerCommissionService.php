<?php

namespace App\Services;

use App\Models\Seller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SellerCommissionService
{
    public function getSummary(?Seller $seller): array
    {
        $defaultRate = (float) (getWebConfig(name: 'sales_commission') ?? 0);
        $hasCustomRate = $seller?->sales_commission_percentage !== null;
        $customRate = $hasCustomRate ? (float) $seller->sales_commission_percentage : null;
        $group = !$hasCustomRate && $seller && Schema::hasTable('business_rate_group_accounts')
            ? DB::table('business_rate_group_accounts as membership')
                ->join('business_rate_groups as groups', 'groups.id', '=', 'membership.group_id')
                ->where('membership.kind', 'commission')->where('membership.account_id', $seller->id)
                ->where('groups.kind', 'commission')->first(['groups.id', 'groups.rate']) : null;
        $effectiveRate = $hasCustomRate ? $customRate : ($group ? (float) $group->rate : $defaultRate);

        return [
            'default_rate' => $defaultRate,
            'custom_enabled' => $hasCustomRate,
            'custom_rate' => $customRate,
            'effective_rate' => $effectiveRate,
            'source' => $hasCustomRate ? 'vendor_override' : ($group ? 'group:'.$group->id : 'system_default'),
            'exempt' => $effectiveRate == 0.0,
        ];
    }

    /**
     * What the vendor really receives for a delivered order: the company rate (frozen when the
     * admin released the order, else the vendor's current rate) comes off the goods amount;
     * the vendor's shipping entitlement is never reduced. The vendor never sees this on the order
     * itself, only on the invoice and in the sales balance after delivery.
     */
    public function deliveredSplit(\App\Models\Order $order, float $goods, float $shipping): array
    {
        $pricing = Schema::hasTable('order_vendor_pricings') ? \App\Models\OrderVendorPricing::where('order_id', $order->id)->first() : null;
        $frozen = $pricing?->snapshot['company_commission_rate'] ?? null;
        $rate = $order->seller_is === 'seller' ? (float) ($frozen ?? $this->currentRate((int) $order->seller_id) ?? 0) : 0.0;
        $rate = max(0.0, min(100.0, $rate));
        $goods = max(0.0, $goods);
        $commission = round($goods * $rate / 100, 2);
        $gross = round($goods + max(0.0, $shipping), 8);

        return ['gross' => $gross, 'goods' => $goods, 'shipping' => max(0.0, $shipping), 'rate' => $rate,
            'commission' => $commission, 'net' => round(max(0.0, $gross - $commission), 8)];
    }

    /** The vendor's company rate right now (settings default, group or vendor override); null when unknown. */
    public function currentRate(int $sellerId): ?float
    {
        if ($sellerId < 1 || !Schema::hasTable('sellers') || !Schema::hasTable('business_settings')) return null;

        return (float) $this->getSummary(Seller::find($sellerId))['effective_rate'];
    }

    public function calculate(string $sellerType, int $sellerId, float $orderTotal): float
    {
        if ($sellerType !== 'seller' || $orderTotal <= 0) {
            return 0;
        }

        $summary = $this->getSummary(Seller::find($sellerId));

        return round(($orderTotal / 100) * $summary['effective_rate'], 2);
    }

    public function updateOverride(Seller $seller, bool $customEnabled, ?float $rate): Seller
    {
        if (auth('admin')->check()) {
            abort_unless(\App\Utils\Helpers::module_permission_check('commission_manage'), 403);
        }
        $before = $seller->sales_commission_percentage;
        $seller->update([
            'sales_commission_percentage' => $customEnabled ? $rate : null,
        ]);
        if (auth('admin')->check() && Schema::hasTable('business_setting_audits')) {
            DB::table('business_setting_audits')->insert(['kind' => 'commission', 'subject_type' => 'vendor',
                'subject_id' => $seller->id, 'before' => json_encode(['rate' => $before]),
                'after' => json_encode(['rate' => $customEnabled ? $rate : null]),
                'admin_id' => auth('admin')->id(), 'created_at' => now()]);
        }

        return $seller->fresh();
    }
}
