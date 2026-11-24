<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EgyptShippingZoneRate extends Model
{
    protected $table = 'egypt_shipping_zone_rates';

    protected $fillable = [
        'country_code',
        'governorate',
        'district',
        'area',
        'street',
        'dispatch_address',
        'dispatch_latitude',
        'dispatch_longitude',
        'normal_cost',
        'sigma_cost',
        'sigma_pricing',
        'included_distance_km',
        'price_per_km',
        'peak_multiplier',
        'sigma_surcharge',
        'normal_available',
        'sigma_available',
        'status',
    ];

    protected $casts = [
        'normal_cost' => 'float',
        'dispatch_latitude' => 'float',
        'dispatch_longitude' => 'float',
        'sigma_cost' => 'float',
        'included_distance_km' => 'float',
        'price_per_km' => 'float',
        'peak_multiplier' => 'float',
        'sigma_surcharge' => 'float',
        'normal_available' => 'boolean',
        'sigma_available' => 'boolean',
        'status' => 'boolean',
    ];

    /** Sigma price rules the admin can pick per row. */
    public const SIGMA_PRICING = ['x3' => 3.0, 'x5' => 5.0, 'manual' => null];

    /** x3 until the admin picks otherwise (also when the column is not migrated yet). */
    public function sigmaPricing(): string
    {
        $mode = (string) ($this->attributes['sigma_pricing'] ?? 'x3');
        if ($mode === 'manual' && $this->sigma_cost === null) {
            return 'x3';
        }
        return array_key_exists($mode, self::SIGMA_PRICING) ? $mode : 'x3';
    }

    /** Multiplier applied to the normal price; manual rows derive it from the saved Sigma price. */
    public function sigmaMultiplier(): float
    {
        $mode = $this->sigmaPricing();
        if ($mode !== 'manual') {
            return self::SIGMA_PRICING[$mode];
        }
        return (float) $this->normal_cost > 0 ? round((float) $this->sigma_cost / (float) $this->normal_cost, 3) : 1.0;
    }

    public static function supportsSigmaPricing(): bool
    {
        static $supported;
        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn((new static)->getTable(), 'sigma_pricing');
    }
}
