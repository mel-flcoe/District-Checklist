<?php

namespace App\Services\Articles;

use App\Models\Article;
use App\Models\ArticleRead;
use App\Models\User;
use App\Services\ArticleSettings;
use App\Services\SafeHtml;
use App\Support\HtmlPasteCleaner;
use App\Support\HtmlWordTeaser;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ArticleService
{
    public function __construct(
        private SafeHtml $safeHtml,
        private HtmlPasteCleaner $pasteCleaner,
        private ArticleAudience $audience,
        private ArticleSettings $settings,
        private ArticleReadHistory $readHistory,
    ) {}

    /**
     * @param  array{
     *     title: string,
     *     body_html: ?string,
     *     audience: string,
     *     audience_role_ids?: list<int>,
     *     is_published: bool,
     *     thumbnail_path: ?string,
     *     clean_paste?: bool
     * }  $data
     */
    public function create(array $data, User $actor): Article
    {
        return DB::transaction(function () use ($data, $actor): Article {
            $article = Article::query()->create([
                'title' => $data['title'],
                'body_html' => $this->prepareBody($data['body_html'] ?? '', (bool) ($data['clean_paste'] ?? true)),
                'thumbnail_path' => $data['thumbnail_path'] ?? null,
                'audience' => $data['audience'],
                'is_published' => $data['is_published'],
                'published_at' => $data['is_published'] ? now() : null,
                'created_by_id' => $actor->id,
                'updated_by_id' => $actor->id,
            ]);

            $this->syncAudienceRoles($article, $data);

            return $article->refresh();
        });
    }

    /**
     * @param  array{
     *     title: string,
     *     body_html: ?string,
     *     audience: string,
     *     audience_role_ids?: list<int>,
     *     is_published: bool,
     *     thumbnail_path: ?string,
     *     clean_paste?: bool
     * }  $data
     */
    public function update(Article $article, array $data, User $actor): Article
    {
        return DB::transaction(function () use ($article, $data, $actor): Article {
            $wasPublished = $article->is_published;
            $publishing = $data['is_published'] && ! $wasPublished;

            $article->fill([
                'title' => $data['title'],
                'body_html' => $this->prepareBody($data['body_html'] ?? '', (bool) ($data['clean_paste'] ?? true)),
                'thumbnail_path' => array_key_exists('thumbnail_path', $data)
                    ? $data['thumbnail_path']
                    : $article->thumbnail_path,
                'audience' => $data['audience'],
                'is_published' => $data['is_published'],
                'published_at' => $data['is_published']
                    ? ($publishing || $article->published_at === null ? now() : $article->published_at)
                    : null,
                'updated_by_id' => $actor->id,
            ]);
            $article->save();
            $this->syncAudienceRoles($article, $data);

            return $article->refresh();
        });
    }

    public function prepareBody(string $html, bool $cleanPaste = true): string
    {
        if ($cleanPaste) {
            $html = $this->pasteCleaner->clean($html);
        }

        return $this->safeHtml->sanitizeArticle($html);
    }

    public function markRead(Article $article, User $user, ?Carbon $at = null): void
    {
        $readAt = $at ?? now();

        DB::transaction(function () use ($article, $user, $readAt): void {
            ArticleRead::query()->updateOrCreate(
                [
                    'article_id' => $article->id,
                    'user_id' => $user->id,
                ],
                [
                    'read_at' => $readAt,
                ],
            );

            $this->readHistory->recordRead($article, $user, $readAt);
        });
    }

    public function markUnread(Article $article, User $user): void
    {
        DB::transaction(function () use ($article, $user): void {
            $deleted = ArticleRead::query()
                ->where('article_id', $article->id)
                ->where('user_id', $user->id)
                ->delete();

            if ($deleted > 0) {
                $this->readHistory->recordUnread($article, $user);
            }
        });
    }

    public function isRead(Article $article, User $user): bool
    {
        return ArticleRead::query()
            ->where('article_id', $article->id)
            ->where('user_id', $user->id)
            ->exists();
    }

    /**
     * @return Collection<int, Article>
     */
    public function listForUser(User $user, bool $unreadOnly = false): Collection
    {
        $query = $this->audience->visibleTo($user)
            ->with(['audienceRoles'])
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if ($unreadOnly) {
            $query->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id));
        }

        return $query->get();
    }

    public function unreadCount(User $user): int
    {
        return $this->audience->visibleTo($user)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->count();
    }

    /**
     * @return array{
     *     id: int,
     *     title: string,
     *     teaser: string,
     *     thumbnail_url: ?string,
     *     published_at: ?string,
     *     audience_label: string,
     *     is_read: bool,
     *     url: string
     * }
     */
    public function serializeForList(Article $article, User $user): array
    {
        return [
            'id' => $article->id,
            'title' => $article->title,
            'teaser' => HtmlWordTeaser::fromHtml($article->body_html),
            'thumbnail_url' => $this->settings->resolveThumbnailUrl($article->thumbnail_path),
            'published_at' => $article->published_at?->toDateTimeString(),
            'audience_label' => $article->audienceLabel(),
            'is_read' => $this->isRead($article, $user),
            'url' => route('articles.show', $article),
        ];
    }

    public function delete(Article $article): void
    {
        DB::transaction(function () use ($article): void {
            $article->reads()->delete();
            $article->readEvents()->delete();
            $article->audienceRoles()->detach();
            $article->delete();
        });
    }

    /**
     * @param  array{audience: string, audience_role_ids?: list<int>}  $data
     */
    private function syncAudienceRoles(Article $article, array $data): void
    {
        $roleIds = [];
        if ($data['audience'] === Article::AUDIENCE_ROLE) {
            $roleIds = array_values(array_unique(array_map(
                'intval',
                $data['audience_role_ids'] ?? []
            )));
        }

        $article->audienceRoles()->sync($roleIds);
    }
}
