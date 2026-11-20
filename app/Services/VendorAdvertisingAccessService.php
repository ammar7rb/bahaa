<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerPackageSubscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VendorAdvertisingAccessService
{
    public function rollout(): ?object
    {
        return config('vendor_advertising.enabled') ? DB::table('vendor_advertising_rollouts')->find(1) : null;
    }

    public function inGrace(int $sellerId): bool
    {
        $rollout = $this->rollout();
        return $rollout && $sellerId <= $rollout->seller_cutoff_id && now()->lt(Carbon::parse($rollout->grace_ends_at));
    }

    public function assertCanCreate(int $sellerId): void
    {
        if (! config('vendor_advertising.enabled') && !config('vendor_product_workspace.enabled')) return;
        $seller = Seller::findOrFail($sellerId);
        if ($seller->activation_status !== null && $seller->activation_status !== 'active') {
            throw ValidationException::withMessages(['activation' => 'يلزم تفعيل حساب التاجر قبل إرسال المنتجات.']);
        }
    }

    /** Read-only eligibility shared by the web and mobile dashboard. */
    public function requiresSubscription(int $sellerId): bool
    {
        if (!config('vendor_advertising.enabled') && !config('vendor_product_workspace.enabled')) return false;

        return ! SellerPackageSubscription::where('seller_id', $sellerId)->where('payment_status', 'paid')
            ->whereIn('status', ['active', 'scheduled'])->where('starts_at', '<=', now())->where('expires_at', '>', now())->exists();
    }

    /** Correlated SQL also protects direct product details and checkout checks. */
    private static ?bool $productGroupsReady = null;

    /**
     * @param bool $productGroups hide grouped products that are not their group's public leader.
     *        Publication decisions (approval, republish) pass false: a hidden group member must
     *        still be approvable so it can take over when it becomes the leader.
     */
    public function constrain($query, bool $productGroups = true): void
    {
        // Same product from several vendors: only the group's leader is listed publicly.
        // Only a positive answer is cached, so the tables are picked up as soon as they exist.
        $groupsReady = app()->runningUnitTests() ? app(ProductGroupService::class)->available()
            : (self::$productGroupsReady === true || (self::$productGroupsReady = app(ProductGroupService::class)->available()));
        if ($productGroups && $groupsReady) {
            $query->whereNotExists(function ($grouped) {
                $grouped->selectRaw('1')->from('product_group_items as grouped_item')
                    ->join('product_groups as grouped_group', 'grouped_group.id', '=', 'grouped_item.product_group_id')
                    ->whereColumn('grouped_item.product_id', 'products.id')
                    ->whereNotNull('grouped_group.leader_product_id')
                    ->whereColumn('grouped_group.leader_product_id', '<>', 'products.id');
            });
        }
        if (! config('vendor_advertising.enabled') && !config('vendor_product_workspace.enabled')) return;
        // Catalog publication is independent of paid advertising placement.
        if (config('vendor_product_workspace.enabled')) {
            $query->whereNotExists(function ($stopped) {
                $stopped->selectRaw('1')->from('vendor_product_workspaces as stopped_workspace')
                    ->whereColumn('stopped_workspace.product_id', 'products.id')
                    ->whereColumn('stopped_workspace.seller_id', 'products.user_id')
                    ->where('stopped_workspace.publication_suspended', true);
            });
        }
        return;
    }

    public function visible(?Product $product, bool $requireApproval = false, bool $productGroups = true): bool
    {
        if (! $product) return false;
        if ($product->added_by === 'admin') return true;
        if ($requireApproval && (config('vendor_advertising.enabled') || config('vendor_product_workspace.enabled'))
            && ((int) $product->request_status !== 1 || (int) $product->status !== 1)) return false;
        $query = Product::withoutGlobalScopes()->whereKey($product->id);
        $this->constrain($query, $productGroups);
        return $query->exists();
    }
}
