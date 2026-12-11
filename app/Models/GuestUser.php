<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class GuestUser
 *
 * @package App\Models
 *
 * @property int $id
 * @property string|null $ip_address
 * @property string|null $fcm_token
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class GuestUser extends Model
{
    use HasFactory;

    public static function verifiedId(mixed $id, mixed $token): ?int
    {
        if (!is_int($id) && !is_string($id)) {
            return null;
        }

        $guestId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($guestId === false || !is_string($token) || strlen($token) !== 64) {
            return null;
        }

        $hash = self::query()->find($guestId)?->access_token_hash;
        return is_string($hash) && hash_equals($hash, hash('sha256', $token))
            ? $guestId
            : null;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'ip_address',
        'fcm_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'id' => 'integer',
        'ip_address' => 'string',
        'fcm_token' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
