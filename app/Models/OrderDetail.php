<?php

namespace App\Models;

use App\Traits\StorageTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Class OrderDetail
 *
 * @property int $id
 * @property int|null $order_id
 * @property int|null $product_id
 * @property int|null $seller_id
 * @property string|null $digital_file_after_sell
 * @property string|null $product_details
 * @property int $qty
 * @property float $price
 * @property float $tax
 * @property float $discount
 * @property string $tax_model
 * @property string $delivery_status
 * @property string $payment_status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property int|null $shipping_method_id
 * @property string|null $variant
 * @property string|null $variation
 * @property string|null $discount_type
 * @property bool $is_stock_decreased
 * @property int|null $refund_request
 * @property Carbon|null $refund_started_at
 *
 * @package App\Models
 */
class OrderDetail extends Model
{
    use StorageTrait;

    protected $hidden = ['vendor_unit_price_snapshot', 'vendor_content_revision'];

    protected $fillable = [
        'product_id',
        'order_id',
        'product_details',
        'price',
        'discount',
        'qty',
        'tax',
        'tax_model',
        'digital_file_after_sell',
        'discount',
        'discount_type',
        'is_stock_decreased',
        'delivery_status',
        'payment_status',
        'shipping_method_id',
        'seller_id',
        'refund_request',
        'refund_started_at',
        'variant',
        'variation',
        'updated_at'
    ];

    protected $casts = [
        'product_id' => 'integer',
        'order_id' => 'integer',
        'price' => 'float',
        'discount' => 'float',
        'qty' => 'integer',
        'tax' => 'float',
        'shipping_method_id' => 'integer',
        'digital_file_after_sell' => 'string',
        'seller_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'refund_request' => 'integer',
        'refund_started_at' => 'datetime',
        'variation' => 'array',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->where('status', 1);
    }

    public function getProductDetailsAttribute($value): ?string
    {
        $workspace = app(\App\Services\VendorProductWorkspaceService::class);
        if (!$value || !$workspace->enabled() || !$workspace->sellerId()) return $value;
        $payload = json_decode($value, true);
        if (!is_array($payload)) return null;
        $payload = $workspace->privatePayload((int) $this->getRawOriginal('product_id'), $payload);
        unset($payload['slug'], $payload['product_url'], $payload['share_url'], $payload['seo_info'], $payload['translations']);
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    //active_product
    public function activeProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class)->where('status', 1);
    }

    //product_all_status
    public function productAllStatus(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->with(['clearanceSale' => function ($query) {
            return $query->active();
        }]);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function scopeForSeller(Builder $query, int $sellerId): Builder
    {
        return $query->where('seller_id', $sellerId)->whereHas('order', fn (Builder $order) => $order
            ->where('seller_is', 'seller')->where('seller_id', $sellerId));
    }

    public function scopeForRegisteredCustomer(Builder $query, int $customerId): Builder
    {
        return $query->whereHas('order', fn (Builder $order) => $order
            ->where('customer_id', $customerId)->where('is_guest', false));
    }

    public function workItem(): HasOne
    {
        return $this->hasOne(OrderWorkItem::class, 'order_detail_id');
    }

    public function refundStatus(): BelongsTo
    {
        return $this->belongsTo(RefundStatus::class, 'refund_request');
    }

    public function refundRequest(): HasMany
    {
        return $this->hasMany(RefundRequest::class, 'order_details_id', 'id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(ShippingAddress::class, 'shipping_address');
    }

    //verification_images
    public function verificationImages(): HasMany
    {
        return $this->hasMany(OrderDeliveryVerification::class, 'order_id', 'order_id');
    }

    public function orderStatusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class, 'order_id', 'order_id');
    }

    public function orderEditHistory()
    {
        return $this->hasMany(OrderEditHistory::class, 'order_id', 'order_id');
    }

    public function latestEditHistory()
    {
        return $this->hasOne(OrderEditHistory::class, 'order_id', 'order_id')->latestOfMany();
    }

    public function getDigitalFileAfterSellFullUrlAttribute(): string|null|array
    {
        $value = $this->digital_file_after_sell;
        if (count($this->storage) > 0) {
            $storage = $this->storage->where('key', 'digital_file_after_sell')->first();
        }
        return $this->storageLink('product/digital-product', $value, $storage['value'] ?? 'public');
    }

    protected $with = ['storage'];
    protected $appends = ['digital_file_after_sell_full_url'];

    protected static function boot(): void
    {
        parent::boot();
        static::created(function ($line) {
            if (\Illuminate\Support\Facades\Schema::hasTable('order_work_items')) {
                app(\App\Services\OrderWorkItemService::class)->ensureForLine($line);
            }
        });
        static::creating(function ($line) {
            $line->forceFill(app(\App\Services\VendorProductWorkspaceService::class)->snapshotOrderLine($line->getAttributes()));
        });
        static::saved(function ($model) {
            if (\Illuminate\Support\Facades\Schema::hasTable('order_work_items')) {
                app(\App\Services\OrderWorkItemService::class)->syncLineStatus($model);
            }
            if ($model->isDirty('digital_file_after_sell')) {
                $storage = config('filesystems.disks.default') ?? 'public';
                DB::table('storages')->updateOrInsert([
                    'data_type' => get_class($model),
                    'data_id' => $model->id,
                    'key' => 'digital_file_after_sell',
                ], [
                    'value' => $storage,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            cacheRemoveByType(type: 'order_details');
        });

        static::deleted(function ($model) {
            cacheRemoveByType(type: 'order_details');
        });
    }
}
