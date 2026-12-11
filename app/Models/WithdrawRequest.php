<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Class WithdrawRequest
 *
 * @property int $id
 * @property int|null $seller_id
 * @property int|null $delivery_man_id
 * @property int|null $admin_id
 * @property string $amount
 * @property int|null $withdrawal_method_id
 * @property array $withdrawal_method_fields
 * @property string|null $transaction_note
 * @property int $approved
 * @property string|null $request_method_type
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 */
class WithdrawRequest extends Model
{
    public function getTransactionNumberAttribute(): string
    {
        return $this->seller_id ? \App\Services\AdministrativeReferenceService::format('seller_payment', (int) $this->id) : (string) $this->id;
    }

    protected $appends = ['transaction_number', 'has_payout_proof'];


    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'seller_id',
        'source_bucket', 'reviewed_at', 'reviewed_by_admin_id', 'processed_by_admin_id', 'payout_due_at', 'payout_reference',
        'request_key',
        'delivery_man_id',
        'admin_id',
        'amount',
        'withdrawal_method_id',
        'vendor_withdraw_method_info_id',
        'withdrawal_method_fields',
        'transaction_note',
        'approved',
        'request_method_type',
        'updated_at'
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'withdrawal_method_fields' => 'array',
        'approved' => 'integer',
        'reviewed_at' => 'datetime', 'payout_due_at' => 'datetime', 'paid_at' => 'datetime',
        'request_method_type' => 'string',
    ];

    /** The receipt path stays private; clients receive has_payout_proof and use the proof endpoint. */
    protected $hidden = ['payout_proof'];

    public function canBeCancelledByVendor(): bool
    {
        return $this->approved === 0 && $this->reviewed_at === null;
    }

    public function getHasPayoutProofAttribute(): bool
    {
        return filled($this->attributes['payout_proof'] ?? null);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }

    /*  delivery_men->deliveryMan*/
    public function deliveryMan(): BelongsTo
    {
        return $this->belongsTo(DeliveryMan::class, 'delivery_man_id');
    }

    /*  withdraw_method->deliveryMan*/
    public function withdrawMethod(): BelongsTo
    {
        return $this->belongsTo(WithdrawalMethod::class, 'withdrawal_method_id');
    }

    public function vendorWithdrawMethodInfo(): BelongsTo
    {
        return $this->belongsTo(VendorWithdrawMethodInfo::class, 'vendor_withdraw_method_info_id');
    }
}
