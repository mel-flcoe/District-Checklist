<?php

namespace App\Services\Admin;

use App\Models\Article;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Articles\ArticleReadHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Filters and CSV rows for District Admin activity logs.
 */
class ActivityLogQuery
{
    public function __construct(
        private ArticleReadHistory $readHistory,
    ) {}

    /**
     * @return array{
     *     user_id: ?int,
     *     date_from: ?string,
     *     date_to: ?string,
     *     outcome: ?string
     * }
     */
    public function emailFilters(Request $request): array
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:dc_user,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'outcome' => ['nullable', 'string', Rule::in([
                EmailLog::OUTCOME_SENT,
                EmailLog::OUTCOME_FAILED,
                EmailLog::OUTCOME_SKIPPED,
            ])],
        ]);

        return [
            'user_id' => isset($validated['user_id']) ? (int) $validated['user_id'] : null,
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
            'outcome' => $validated['outcome'] ?? null,
        ];
    }

    /**
     * @param  array{user_id: ?int, date_from: ?string, date_to: ?string, outcome: ?string}  $filters
     * @return Builder<EmailLog>
     */
    public function emailLogs(array $filters): Builder
    {
        return EmailLog::query()
            ->with('user')
            ->when($filters['user_id'], fn (Builder $query, int $userId) => $query->where('user_id', $userId))
            ->when($filters['date_from'], fn (Builder $query, string $from) => $this->whereEmailLogDate($query, '>=', $from))
            ->when($filters['date_to'], fn (Builder $query, string $to) => $this->whereEmailLogDate($query, '<=', $to))
            ->when($filters['outcome'], fn (Builder $query, string $outcome) => $query->where('outcome', $outcome))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    /**
     * Digest rows use digest_date. Manual notification rows have no digest date and use occurred_at.
     *
     * @param  Builder<EmailLog>  $query
     * @return Builder<EmailLog>
     */
    private function whereEmailLogDate(Builder $query, string $operator, string $date): Builder
    {
        return $query->where(function (Builder $inner) use ($operator, $date): void {
            $inner->whereDate('digest_date', $operator, $date)
                ->orWhere(function (Builder $manual) use ($operator, $date): void {
                    $manual->whereNull('digest_date')
                        ->whereDate('occurred_at', $operator, $date);
                });
        });
    }

    /**
     * @return array{view: string, user_id: ?int, article_id: ?int}
     */
    public function articleReadFilters(Request $request): array
    {
        $validated = $request->validate([
            'view' => ['nullable', 'string', Rule::in(['user', 'article'])],
            'user_id' => ['nullable', 'integer', 'exists:dc_user,id'],
            'article_id' => ['nullable', 'integer', 'exists:dc_article,id'],
        ]);

        $view = $validated['view'] ?? 'user';

        return [
            'view' => $view,
            'user_id' => isset($validated['user_id']) ? (int) $validated['user_id'] : null,
            'article_id' => isset($validated['article_id']) ? (int) $validated['article_id'] : null,
        ];
    }

    /**
     * @return Collection<int, User>
     */
    public function usersForSelect(): Collection
    {
        return User::query()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Article>
     */
    public function articlesForSelect(): Collection
    {
        return Article::query()
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array{user_id: ?int, date_from: ?string, date_to: ?string, outcome: ?string}  $filters
     */
    public function emailCsv(array $filters): string
    {
        $rows = $this->emailLogs($filters)->get();
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }

        fputcsv($stream, [
            'user_name',
            'recipient_email',
            'digest_date',
            'occurred_at',
            'outcome',
            'reason',
            'subject',
            'task_line_count',
        ]);

        foreach ($rows as $log) {
            fputcsv($stream, [
                $this->userLabel($log->user),
                $log->recipient_email,
                $log->digest_date?->toDateString() ?? '',
                $this->formatDateTime($log->occurred_at),
                $log->outcome,
                $log->reason ?? '',
                $log->subject ?? '',
                $log->task_line_count ?? '',
            ]);
        }

        rewind($stream);
        $csv = stream_get_contents($stream) ?: '';
        fclose($stream);

        return $csv;
    }

    /**
     * @param  array{view: string, user_id: ?int, article_id: ?int}  $filters
     */
    public function articleReadCsv(array $filters): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }

        if ($filters['view'] === 'article') {
            fputcsv($stream, [
                'list',
                'article_title',
                'user_name',
                'user_email',
                'last_read_at',
                'currently_unread',
            ]);

            $article = $filters['article_id']
                ? Article::query()->find($filters['article_id'])
                : null;

            if ($article) {
                $data = $this->readHistory->readersForArticle($article);

                foreach ($data['readers'] as $row) {
                    fputcsv($stream, [
                        'read',
                        $article->title,
                        $this->userLabel($row['user']),
                        $row['user']->email,
                        $this->formatDateTime($row['last_read_at']),
                        $row['currently_unread'] ? 'yes' : 'no',
                    ]);
                }

                foreach ($data['unread_audience'] as $user) {
                    fputcsv($stream, [
                        'not_read',
                        $article->title,
                        $this->userLabel($user),
                        $user->email,
                        '',
                        'yes',
                    ]);
                }
            }
        } else {
            fputcsv($stream, [
                'user_name',
                'user_email',
                'article_title',
                'last_read_at',
                'currently_unread',
            ]);

            $user = $filters['user_id']
                ? User::query()->find($filters['user_id'])
                : null;

            if ($user) {
                foreach ($this->readHistory->articlesForUser($user) as $row) {
                    fputcsv($stream, [
                        $this->userLabel($user),
                        $user->email,
                        $row['article']->title,
                        $this->formatDateTime($row['last_read_at']),
                        $row['currently_unread'] ? 'yes' : 'no',
                    ]);
                }
            }
        }

        rewind($stream);
        $csv = stream_get_contents($stream) ?: '';
        fclose($stream);

        return $csv;
    }

    public function userLabel(?User $user): string
    {
        if ($user === null) {
            return '';
        }

        return trim($user->first_name.' '.$user->last_name);
    }

    public function formatDateTime(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $date = $value instanceof Carbon ? $value : Carbon::parse($value);

        return $date->timezone(config('app.timezone'))->format('M d, Y g:i A');
    }
}
