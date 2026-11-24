<?php

namespace App\Services;

use App\Models\Product;

class HomepageEditorialService
{
    public function eligibleProducts()
    {
        // Group the legacy active scope's seller/admin OR before adding editorial restrictions.
        return Product::query()->where(fn ($q) => $q->active())->where('added_by', 'seller')
            ->where('status', 1)->where('request_status', 1)->homepageVisible()
            ->whereHas('seller', fn ($q) => $q->where('status', 'approved'));
    }

    /**
     * Every approved, active vendor product the administrator may place on the
     * homepage. Placing one marks it homepage-visible (see markPlaced), which is
     * the same editorial decision as approving it "for the homepage" in review.
     */
    public function selectableProducts()
    {
        return Product::query()->where(fn ($q) => $q->active())->where('added_by', 'seller')
            ->where('status', 1)->where('request_status', 1)
            ->whereHas('seller', fn ($q) => $q->where('status', 'approved'));
    }

    public function markPlaced(array $ids): void
    {
        if ($ids) Product::query()->whereIn('id', $ids)->where('is_homepage_visible', '!=', 1)->update(['is_homepage_visible' => 1]);
    }
}
