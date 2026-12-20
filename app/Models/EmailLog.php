<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Per-user email outcome: digest sent, failed, or skipped, including a manual daily send.
 *
 * @property int $id
 * @property int $user_id
 * @property string $recipient_email
 * @property Carbon|null $digest_date
 * @property Carbon $occurred_at
 * @property string $outcome
 * @property string|null $reason
 * @property string|null $subject
 * @property int|null $task_line_count
 */
class EmailLog extends Model
{
    public const OUTCOME_SENT = 'sent';

    public const OUTCOME_FAILED = 'failed';

    public const OUTCOME_SKIPPED = 'skipped';

    public $timestamps = false;

    protected $table = 'dc_email_log';

    protected $fillable = [
        'user_id',
        'recipient_email',
        'digest_date',
        'occurred_at',
        'outcome',
        'reason',
        'subject',
        'task_line_count',
    ];

    protected function casts(): array
    {
        return [
            'digest_date' => 'date',
            'occurred_at' => 'datetime',
            'task_line_count' => 'integer',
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
}
