<?php

namespace App\Services\Notifications;

use App\Models\DigestSendLog;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\DigestSettings;
use App\Services\Tasks\TaskQueryService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Builds one HTML digest payload per active user per calendar day.
 */
class DigestAssembler
{
    public function __construct(
        private TaskQueryService $tasks,
        private DigestEligibility $eligibility,
        private DigestSettings $digestSettings,
    ) {}

    /**
     * @return array{
     *     user: User,
     *     digest_date: string,
     *     own_tasks: list<TaskInstance>,
     *     school_status_tasks: list<TaskInstance>,
     *     has_past_due: bool
     * }|null
     */
    public function assembleForUser(User $user, ?CarbonInterface $today = null): ?array
    {
        if ($user->is_disabled) {
            return null;
        }

        $today = ($today ?? now($this->digestSettings->timezone()))->copy()->startOfDay();
        $digestDate = $today->toDateString();

        $alreadySent = DigestSendLog::query()
            ->where('user_id', $user->id)
            ->whereDate('digest_date', $digestDate)
            ->exists();

        if ($alreadySent) {
            return null;
        }

        $ownTasks = $this->eligibleOwnTasks($user, $today);
        $schoolStatusTasks = $this->sortTasks(
            collect($this->tasks->digestSchoolStatusTasks($user, $today))
                ->each->loadMissing(['school', 'targetRole', 'definition'])
                ->all(),
        );

        if ($ownTasks === [] && $schoolStatusTasks === []) {
            return null;
        }

        $allForPastDue = array_merge($ownTasks, $schoolStatusTasks);

        return [
            'user' => $user,
            'digest_date' => $digestDate,
            'own_tasks' => $ownTasks,
            'school_status_tasks' => $schoolStatusTasks,
            'has_past_due' => $this->tasksIncludePastDue($allForPastDue, $today),
        ];
    }

    /**
     * @return Collection<int, array{user: User, digest_date: string, own_tasks: list<TaskInstance>, school_status_tasks: list<TaskInstance>, has_past_due: bool}>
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
     * @return list<TaskInstance>
     */
    private function eligibleOwnTasks(User $user, CarbonInterface $today): array
    {
        $openTasks = $this->tasks->myCompletableTasks($user);
        $openTasks->each->loadMissing(['school', 'targetRole', 'definition']);
        if ($openTasks->isEmpty()) {
            return [];
        }

        $eligible = $openTasks->filter(
            fn (TaskInstance $task) => $task->due_date
                && $this->eligibility->isEligible($task->due_date, $today),
        );

        return $this->sortTasks($eligible->all());
    }

    /**
     * @param  list<TaskInstance>  $tasks
     * @return list<TaskInstance>
     */
    private function sortTasks(array $tasks): array
    {
        usort($tasks, function (TaskInstance $a, TaskInstance $b): int {
            $dueCmp = $a->due_date->toDateString() <=> $b->due_date->toDateString();
            if ($dueCmp !== 0) {
                return $dueCmp;
            }

            return $a->id <=> $b->id;
        });

        return $tasks;
    }

    /**
     * @param  list<TaskInstance>  $tasks
     */
    private function tasksIncludePastDue(array $tasks, CarbonInterface $today): bool
    {
        return collect($tasks)->contains(
            fn (TaskInstance $task) => $task->due_date && $task->due_date->copy()->startOfDay()->lt($today),
        );
    }
}
