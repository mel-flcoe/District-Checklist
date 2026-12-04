<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\Tasks\TaskQueryService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Builds one daily digest payload per person from incomplete assigned tasks.
 * Skips lines already recorded in dc_notification_log for the digest date.
 */
class DigestAssembler
{
    public function __construct(
        private TaskQueryService $tasks,
    ) {}

    /**
     * @return array{
     *     user: User,
     *     digest_date: string,
     *     lines: list<array{task: TaskInstance, bucket: string}>
     * }|null
     */
    public function assembleForUser(User $user, ?CarbonInterface $today = null): ?array
    {
        if ($user->is_disabled) {
            return null;
        }

        $today = ($today ?? now('America/New_York'))->copy()->startOfDay();
        $digestDate = $today->toDateString();

        $openTasks = $this->tasks->myCompletableTasks($user);
        if ($openTasks->isEmpty()) {
            return null;
        }

        $alreadySent = NotificationLog::query()
            ->where('user_id', $user->id)
            ->whereDate('digest_date', $digestDate)
            ->get()
            ->mapWithKeys(fn (NotificationLog $log) => [
                $log->task_instance_id.':'.$log->reminder_bucket => true,
            ]);

        $lines = [];

        foreach ($openTasks as $task) {
            $bucket = ReminderBucket::forDueDate($task->due_date, $today);
            if ($bucket === null) {
                continue;
            }

            $key = $task->id.':'.$bucket;
            if ($alreadySent->has($key)) {
                continue;
            }

            $lines[] = [
                'task' => $task,
                'bucket' => $bucket,
            ];
        }

        if ($lines === []) {
            return null;
        }

        usort($lines, function (array $a, array $b): int {
            $bucketCmp = ReminderBucket::sortKey($a['bucket']) <=> ReminderBucket::sortKey($b['bucket']);
            if ($bucketCmp !== 0) {
                return $bucketCmp;
            }

            $dueCmp = $a['task']->due_date->toDateString() <=> $b['task']->due_date->toDateString();
            if ($dueCmp !== 0) {
                return $dueCmp;
            }

            return $a['task']->id <=> $b['task']->id;
        });

        return [
            'user' => $user,
            'digest_date' => $digestDate,
            'lines' => $lines,
        ];
    }

    /**
     * @return Collection<int, array{user: User, digest_date: string, lines: list<array{task: TaskInstance, bucket: string}>}>
     */
    public function assembleAll(?CarbonInterface $today = null): Collection
    {
        return User::query()
            ->active()
            ->orderBy('id')
            ->get()
            ->map(fn (User $user) => $this->assembleForUser($user, $today))
            ->filter()
            ->values();
    }

    /**
     * Pure bucket helper for tests — which bucket a due date maps to on a given day.
     */
    public function bucketForDueDate(CarbonInterface $dueDate, ?CarbonInterface $today = null): ?string
    {
        $today = ($today ?? now('America/New_York'))->copy()->startOfDay();

        return ReminderBucket::forDueDate($dueDate, $today);
    }
}
