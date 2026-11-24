<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerPayoutMethod extends Model
{
    public const TYPES = ['mobile_wallet' => 'محفظة موبايل', 'instapay' => 'InstaPay', 'bank' => 'حساب بنكي'];

    protected $fillable = ['customer_id', 'type', 'details', 'status', 'reviewed_by', 'reviewed_at', 'review_note'];
    protected $casts = ['customer_id' => 'integer', 'details' => 'array', 'reviewed_at' => 'datetime'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** One readable line, e.g. "InstaPay · ahmed@instapay · أحمد علي". */
    public function summary(): string
    {
        $d = $this->details ?? [];
        $main = match ($this->type) {
            'bank' => trim(($d['bank_name'] ?? '').' '.($d['account_number'] ?? '')),
            'instapay' => (string) ($d['address'] ?? ''),
            default => (string) ($d['phone'] ?? ''),
        };
        return collect([$this->label(), $main, $d['holder_name'] ?? null])->filter()->implode(' · ');
    }
}
