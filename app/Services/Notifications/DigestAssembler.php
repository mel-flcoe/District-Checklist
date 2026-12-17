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
 * Builds one HTML digest payload per active user per school (plus an org bucket) per day.
 */
class DigestAssembler
{
    public function __construct(
        private TaskQueryService $tasks,
        private DigestEligibility $eligibility,
        private DigestSettings $digestSettings,
    ) {}

    /**
     * @return list<array{
     *     user: User,
     *     digest_date: string,
     *     school_id: int,
     *     school_name: string,
     *     tasks: list<TaskInstance>,
     *     has_past_due: bool
     * }>
     */
    public function assembleDigestsForUser(User $user, ?CarbonInterface $today = null): array
    {
        if ($user->is_disabled) {
            return [];
        }

        $today = ($today ?? now($this->digestSettings->timezone()))->copy()->startOfDay();
        $digestDate = $today->toDateString();

        $openTasks = $this->tasks->myCompletableTasks($user);
        if ($openTasks->isEmpty()) {
            return [];
        }

        $eligible = $openTasks->filter(
            fn (TaskInstance $task) => $task->due_date
                && $this->eligibility->isEligible($task->due_date, $today),
        );

        if ($eligible->isEmpty()) {
            return [];
        }

        $alreadySent = DigestSendLog::query()
            ->where('user_id', $user->id)
            ->whereDate('digest_date', $digestDate)
            ->pluck('school_id')
            ->flip();

        /** @var Collection<int|string, Collection<int, TaskInstance>> $grouped */
        $grouped = $eligible->groupBy(
            fn (TaskInstance $task) => DigestSendLog::schoolScopeKey($task->school_id),
        );

        $digests = [];

        foreach ($grouped as $schoolScopeId => $tasks) {
            $schoolScopeId = (int) $schoolScopeId;
            if ($alreadySent->has($schoolScopeId)) {
                continue;
            }

            $schoolName = $this->schoolDisplayName($tasks->first(), $schoolScopeId);

            $sorted = $tasks->sort(function (TaskInstance $a, TaskInstance $b): int {
                $dueCmp = $a->due_date->toDateString() <=> $b->due_date->toDateString();
                if ($dueCmp !== 0) {
                    return $dueCmp;
                }

                return $a->id <=> $b->id;
            })->values()->all();

            $hasPastDue = collect($sorted)->contains(
                fn (TaskInstance $task) => $task->due_date->lt($today),
            );

            $digests[] = [
                'user' => $user,
                'digest_date' => $digestDate,
                'school_id' => $schoolScopeId,
                'school_name' => $schoolName,
                'tasks' => $sorted,
                'has_past_due' => $hasPastDue,
            ];
        }

        return $digests;
    }

    /**
     * @return Collection<int, array{user: User, digest_date: string, school_id: int, school_name: string, tasks: list<TaskInstance>, has_past_due: bool}>
     */
    public function assembleAll(?CarbonInterface $today = null): Collection
    {
        return User::query()
            ->active()
            ->orderBy('id')
            ->get()
            ->flatMap(fn (User $user) => $this->assembleDigestsForUser($user, $today))
            ->values();
    }

    private function schoolDisplayName(TaskInstance $sample, int $schoolScopeId): string
    {
        if ($schoolScopeId === DigestSendLog::ORGANIZATION_SCHOOL_ID) {
            return $this->digestSettings->organizationName();
        }

        return $sample->school?->name ?? 'School';
    }
}