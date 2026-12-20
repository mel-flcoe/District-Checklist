<?php

namespace App\Services\Articles;

use App\Models\Article;
use App\Models\ArticleRead;
use App\Models\ArticleReadEvent;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Append-only article read history used by admin logs.
 */
class ArticleReadHistory
{
    public function __construct(
        private ArticleAudience $audience,
    ) {}

    public function recordRead(Article $article, User $user, ?CarbonInterface $at = null): void
    {
        ArticleReadEvent::query()->create([
            'article_id' => $article->id,
            'user_id' => $user->id,
            'event' => ArticleReadEvent::EVENT_READ,
            'occurred_at' => $at ?? now(),
        ]);
    }

    public function recordUnread(Article $article, User $user, ?CarbonInterface $at = null): void
    {
        ArticleReadEvent::query()->create([
            'article_id' => $article->id,
            'user_id' => $user->id,
            'event' => ArticleReadEvent::EVENT_UNREAD,
            'occurred_at' => $at ?? now(),
        ]);
    }

    /**
     * Articles this user has ever read, including those later marked unread.
     *
     * @return Collection<int, array{
     *     article: Article,
     *     last_read_at: CarbonInterface,
     *     currently_unread: bool
     * }>
     */
    public function articlesForUser(User $user): Collection
    {
        $events = ArticleReadEvent::query()
            ->with(['article.audienceRoles'])
            ->where('user_id', $user->id)
            ->where('event', ArticleReadEvent::EVENT_READ)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get();

        $currentlyReadIds = ArticleRead::query()
            ->where('user_id', $user->id)
            ->pluck('article_id')
            ->all();

        $rows = [];

        foreach ($events as $event) {
            if ($event->article === null || isset($rows[$event->article_id])) {
                continue;
            }

            $rows[$event->article_id] = [
                'article' => $event->article,
                'last_read_at' => $event->occurred_at,
                'currently_unread' => ! in_array($event->article_id, $currentlyReadIds, true),
            ];
        }

        return collect(array_values($rows));
    }

    /**
     * @return array{
     *     readers: Collection<int, array{user: User, last_read_at: CarbonInterface, currently_unread: bool}>,
     *     unread_audience: Collection<int, User>
     * }
     */
    public function readersForArticle(Article $article): array
    {
        $events = ArticleReadEvent::query()
            ->with('user')
            ->where('article_id', $article->id)
            ->where('event', ArticleReadEvent::EVENT_READ)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get();

        $currentlyReadIds = ArticleRead::query()
            ->where('article_id', $article->id)
            ->pluck('user_id')
            ->all();

        $readers = [];

        foreach ($events as $event) {
            if ($event->user === null || isset($readers[$event->user_id])) {
                continue;
            }

            $readers[$event->user_id] = [
                'user' => $event->user,
                'last_read_at' => $event->occurred_at,
                'currently_unread' => ! in_array($event->user_id, $currentlyReadIds, true),
            ];
        }

        $audience = $this->audienceUsers($article);
        $unread = $audience
            ->reject(fn (User $user) => in_array($user->id, $currentlyReadIds, true))
            ->values();

        return [
            'readers' => collect(array_values($readers)),
            'unread_audience' => $unread,
        ];
    }

    /**
     * Active users who can currently view this article under the multi-role audience rules.
     *
     * @return Collection<int, User>
     */
    public function audienceUsers(Article $article): Collection
    {
        return User::query()
            ->active()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get()
            ->filter(fn (User $user) => $this->audience->userCanView($user, $article))
            ->values();
    }
}
