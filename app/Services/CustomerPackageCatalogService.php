<?php
namespace App\Services;
use App\Models\CustomerPurchasePackage;
use Illuminate\Database\Eloquent\Builder;

class CustomerPackageCatalogService
{
    public function query(): Builder
    {
        $query=CustomerPurchasePackage::where('is_custom',0);
        // The three base tiers plus any package the administration added (tier "tier-<n>").
        return \Illuminate\Support\Facades\Schema::hasColumn('customer_purchase_packages','customer_tier')
            ? $query->where(fn ($q) => $q->whereIn('customer_tier',self::BASE_TIERS)->orWhere('customer_tier','like','tier-%'))
            : $query->whereRaw('LOWER(name) IN (?,?,?)',self::BASE_TIERS);
    }
    public const BASE_TIERS = ['silver','gold','diamond'];
    /** Silver, Gold and Diamond stay; packages the administration added can be deleted when unused. */
    public function isBase(object $package): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('customer_purchase_packages','customer_tier') && $package->customer_tier !== null
            ? in_array($package->customer_tier, self::BASE_TIERS, true)
            : in_array(mb_strtolower((string) $package->name), self::BASE_TIERS, true);
    }
    public function available(): Builder { return $this->query()->where('status',1)->orderBy('sort_order')->orderBy('id'); }
    public function token(object $item, string $kind): string
    {
        $fields=$kind==='offer'?['id','name','price','allowance','active']:['id','name','package_price','purchase_limit','renewal_price','status','customer_tier'];
        $values=[];foreach($fields as $field)$values[$field]=$item->$field;
        return hash('sha256',json_encode([$kind,$values],JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION));
    }
}
