<?php

namespace App\Services\Notifications;

use App\Models\DigestSendLog;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\DigestSettings;
use App\Services\Tasks\TaskDisplayStatus;
use App\Services\Tasks\TaskQueryService;
use App\Services\Tasks\UserAuthorization;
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
        private UserAuthorization $authorization,
    ) {}

    /**
     * @return array{
     *     user: User,
     *     digest_date: string,
     *     outcome: 'send'|'skipped',
     *     skip_reason: ?string,
     *     digest: array{
     *         user: User,
     *         digest_date: string,
     *         own_tasks: list<TaskInstance>,
     *         school_status_tasks: list<TaskInstance>,
     *         has_past_due: bool
     *     }|null
     * }
     */
    public function evaluateForUser(User $user, ?CarbonInterface $today = null): array
    {
        $today = ($today ?? now($this->digestSettings->timezone()))->copy()->startOfDay();
        $digestDate = $today->toDateString();

        if ($user->is_disabled) {
            return $this->skipped($user, $digestDate, DigestSkipReason::DISABLED);
        }

        $alreadySent = DigestSendLog::query()
            ->where('user_id', $user->id)
            ->whereDate('digest_date', $digestDate)
            ->exists();

        if ($alreadySent) {
            return $this->skipped($user, $digestDate, DigestSkipReason::ALREADY_SENT);
        }

        $digest = $this->buildDigest($user, $today, $digestDate);

        if ($digest === null) {
            return $this->skipped($user, $digestDate, $this->skipReasonWhenNoLines($user, $today));
        }

        return [
            'user' => $user,
            'digest_date' => $digestDate,
            'outcome' => 'send',
            'skip_reason' => null,
            'digest' => $digest,
        ];
    }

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
        return $this->evaluateForUser($user, $today)['digest'];
    }

    /**
     * Daily digest payload for a District Admin manual send.
     * Does not apply the once-per-day send guard.
     *
     * @return array{
     *     digest_date: string,
     *     skip_reason: ?string,
     *     digest: array{
     *         user: User,
     *         digest_date: string,
     *         own_tasks: list<TaskInstance>,
     *         school_status_tasks: list<TaskInstance>,
     *         has_past_due: bool
     *     }|null
     * }
     */
    public function evaluateForManualSend(User $user, ?CarbonInterface $today = null): array
    {
        $today = ($today ?? now($this->digestSettings->timezone()))->copy()->startOfDay();
        $digestDate = $today->toDateString();

        if ($user->is_disabled) {
            return [
                'digest_date' => $digestDate,
                'skip_reason' => DigestSkipReason::DISABLED,
                'digest' => null,
            ];
        }

        $digest = $this->buildDigest($user, $today, $digestDate);

        if ($digest === null) {
            return [
                'digest_date' => $digestDate,
                'skip_reason' => $this->skipReasonWhenNoLines($user, $today),
                'digest' => null,
            ];
        }

        return [
            'digest_date' => $digestDate,
            'skip_reason' => null,
            'digest' => $digest,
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
     * @return array{
     *     user: User,
     *     digest_date: string,
     *     own_tasks: list<TaskInstance>,
     *     school_status_tasks: list<TaskInstance>,
     *     has_past_due: bool
     * }|null
     */
    private function buildDigest(User $user, CarbonInterface $today, string $digestDate): ?array
    {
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
     * @return array{
     *     user: User,
     *     digest_date: string,
     *     outcome: 'skipped',
     *     skip_reason: string,
     *     digest: null
     * }
     */
    private function skipped(User $user, string $digestDate, string $reason): array
    {
        return [
            'user' => $user,
            'digest_date' => $digestDate,
            'outcome' => 'skipped',
            'skip_reason' => $reason,
            'digest' => null,
        ];
    }

    private function skipReasonWhenNoLines(User $user, CarbonInterface $today): string
    {
        $openOwn = $this->mayReceiveOwnTaskDigest($user)
            ? $this->tasks->myCompletableTasks($user)
            : collect();
        $hasOwnOutsideWindow = $openOwn->contains(
            fn (TaskInstance $task) => $task->due_date
                && ! $this->eligibility->isEligible($task->due_date, $today),
        );

        if ($hasOwnOutsideWindow) {
            return DigestSkipReason::DUE_DATE_OUTSIDE_WINDOW;
        }

        if ($this->hasSchoolStatusOutsideWindow($user, $today)) {
            return DigestSkipReason::DUE_DATE_OUTSIDE_WINDOW;
        }

        if ($this->mayReceiveOwnTaskDigest($user) && $this->hasRoleOrSchoolMismatch($user)) {
            return DigestSkipReason::ROLE_OR_SCHOOL_MISMATCH;
        }

        return DigestSkipReason::NO_QUALIFYING_TASKS;
    }

    private function hasSchoolStatusOutsideWindow(User $user, CarbonInterface $today): bool
    {
        return $this->tasks->digestSchoolStatusOpenTasks($user)
            ->contains(function (TaskInstance $instance) use ($today) {
                return $instance->due_date && ! $this->eligibility->isEligible($instance->due_date, $today);
            });
    }

    /**
     * Own-task digest lines go to school staff, and to a District Manager
     * only when that manager is assigned to at least one school.
     * District View and District Admin do not receive own-task digests.
     */
    private function mayReceiveOwnTaskDigest(User $user): bool
    {
        if ($user->is_district_manager) {
            return $user->managesSchools();
        }

        if ($user->is_district_admin || $user->is_district_view) {
            return false;
        }

        return true;
    }

    private function hasRoleOrSchoolMismatch(User $user): bool
    {
        $roleIds = [];

        foreach ($this->authorization->activeAssignments($user) as $assignment) {
            $role = $assignment->role;
            if (! $role || ! $role->can_complete_own) {
                continue;
            }

            $roleIds[] = (int) $role->id;
        }

        if ($roleIds === []) {
            return false;
        }

        $openForRoles = TaskInstance::query()
            ->where('instance_status', 'open')
            ->whereIn('target_role_id', array_values(array_unique($roleIds)))
            ->get();

        if ($openForRoles->isEmpty()) {
            return false;
        }

        $hasMatched = false;
        $hasUnmatched = false;

        foreach ($openForRoles as $instance) {
            if ($this->authorization->hasMatchingTargetAssignment($user, $instance, requireCompleteOwn: true)) {
                $hasMatched = true;
            } else {
                $hasUnmatched = true;
            }
        }

        return $hasUnmatched && ! $hasMatched;
    }

    /**
     * @return list<TaskInstance>
     */
    private function eligibleOwnTasks(User $user, CarbonInterface $today): array
    {
        if (! $this->mayReceiveOwnTaskDigest($user)) {
            return [];
        }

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
            fn (TaskInstance $task) => TaskDisplayStatus::dueDateIsPastDue($task->due_date, $today),
        );
    }
}
