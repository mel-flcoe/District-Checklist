<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only article read / unread history.
 *
 * @property int $id
 * @property int $article_id
 * @property int $user_id
 * @property string $event
 * @property Carbon $occurred_at
 */
class ArticleReadEvent extends Model
{
    public const EVENT_READ = 'read';

    public const EVENT_UNREAD = 'unread';

    protected $table = 'dc_article_read_event';

    protected $fillable = [
        'article_id',
        'user_id',
        'event',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'article_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
