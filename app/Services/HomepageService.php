<?php

namespace App\Services;

use App\Models\User;
use App\Services\Articles\ArticleService;
use App\Services\Tasks\TaskDisplayStatus;
use App\Services\Tasks\TaskQueryService;
use App\Support\HtmlWordTeaser;

/**
 * Assembles the signed-in homepage: pending tasks + unread articles + counts bar.
 */
class HomepageService
{
    public function __construct(
        private TaskQueryService $tasks,
        private ArticleService $articles,
    ) {}

    /**
     * @return array{
     *     tasks: list<array<string, mixed>>,
     *     articles: list<array<string, mixed>>,
     *     pending_task_count: int,
     *     unread_article_count: int,
     *     has_past_due: bool,
     *     show_tasks_section: bool
     * }
     */
    public function forUser(User $user): array
    {
        $taskRows = $this->tasks->myCompletableTasks($user)
            ->map(fn ($instance) => $this->tasks->serializeForUser($instance, $user))
            ->values()
            ->all();

        $articleRows = $this->articles->listForUser($user, unreadOnly: true)
            ->map(function ($article) use ($user) {
                $row = $this->articles->serializeForList($article, $user);
                $row['teaser'] = HtmlWordTeaser::fromHtml($article->body_html);

                return $row;
            })
            ->values()
            ->all();

        $hasPastDue = collect($taskRows)->contains(
            fn (array $task) => ($task['display_status'] ?? null) === TaskDisplayStatus::PAST_DUE
                || ($task['is_past_due'] ?? false),
        );

        return [
            'tasks' => $taskRows,
            'articles' => $articleRows,
            'pending_task_count' => count($taskRows),
            'unread_article_count' => count($articleRows),
            'has_past_due' => $hasPastDue,
            'show_tasks_section' => $taskRows !== [],
        ];
    }
}
