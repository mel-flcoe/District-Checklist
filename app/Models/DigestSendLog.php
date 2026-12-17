<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DigestSendLog extends Model
{
    public const ORGANIZATION_SCHOOL_ID = 0;

    public $timestamps = false;

    protected $table = 'dc_digest_send_log';

    protected $fillable = [
        'user_id',
        'digest_date',
        'school_id',
        'sent_on',
    ];

    protected function casts(): array
    {
        return [
            'digest_date' => 'date',
            'sent_on' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $log): void {
            $log->created_at ??= now();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function schoolScopeKey(?int $schoolId): int
    {
        return $schoolId ?? self::ORGANIZATION_SCHOOL_ID;
    }
}