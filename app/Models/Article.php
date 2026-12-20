<?php

namespace App\Models;

use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * District announcement / article with role or all-users audience.
 *
 * @property int $id
 * @property string $title
 * @property string $body_html
 * @property string|null $thumbnail_path
 * @property string $audience
 * @property bool $is_published
 * @property Carbon|null $published_at
 * @property int $created_by_id
 * @property int|null $updated_by_id
 */
class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory;

    public const AUDIENCE_ALL = 'all';

    public const AUDIENCE_ROLE = 'role';

    protected $table = 'dc_article';

    protected $fillable = [
        'title',
        'body_html',
        'thumbnail_path',
        'audience',
        'is_published',
        'published_at',
        'created_by_id',
        'updated_by_id',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function audienceRoles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'dc_article_role',
            'article_id',
            'role_id'
        )->withPivot('created_at');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(ArticleRead::class, 'article_id');
    }

    public function readEvents(): HasMany
    {
        return $this->hasMany(ArticleReadEvent::class, 'article_id');
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isAudienceAll(): bool
    {
        return $this->audience === self::AUDIENCE_ALL;
    }

    public function audienceLabel(): string
    {
        if ($this->isAudienceAll()) {
            return 'All users';
        }

        $names = $this->audienceRoles
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->pluck('name')
            ->filter()
            ->values();

        if ($names->isEmpty()) {
            return 'Role';
        }

        return $names->implode(', ');
    }
}
