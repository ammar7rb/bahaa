<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ContactMessage
 *
 * @property int $id Primary
 * @property string $name
 * @property string $email
 * @property string $mobile_number
 * @property string $subject
 * @property string $message
 * @property bool $seen
 * @property string $feedback
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string $reply
 *
 * @package App\Models
 */
class Contact extends Model
{
    protected $casts = [
        'id' => 'integer',
        'seen' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $fillable = [
        'sender_type',
        'mobile_support_token_hash',
        'name',
        'email',
        'mobile_number',
        'subject',
        'message',
        'seen',
        'feedback',
        'reply',
    ];

    protected $table = 'contacts';
    protected $hidden = ['mobile_support_token_hash'];

    /**
     * Older app builds sent the translation key itself (e.g. password_reset_support_subject)
     * as the subject/message. Known keys are stored and shown as their Arabic text.
     */
    public const KNOWN_TEXT_KEYS = [
        'password_reset_support_subject' => 'طلب إعادة تعيين كلمة المرور',
        'password_reset_support_request_message' => 'أحتاج إلى المساعدة في إعادة تعيين كلمة المرور. يرجى التواصل معي بعد التحقق من بيانات حسابي.',
        'password_reset_support_title' => 'دعم إعادة تعيين كلمة المرور',
    ];

    public static function humanize(?string $text): ?string
    {
        return $text === null ? null : (self::KNOWN_TEXT_KEYS[trim($text)] ?? $text);
    }

    protected static function booted(): void
    {
        static::saving(function (Contact $contact): void {
            foreach (['subject', 'message'] as $field) {
                if (isset($contact->attributes[$field])) $contact->attributes[$field] = self::humanize($contact->attributes[$field]);
            }
        });
    }

    public function getSubjectAttribute($value): ?string { return self::humanize($value); }
    public function getMessageAttribute($value): ?string { return self::humanize($value); }
}
