<?php

namespace App\Services\Tasks;

use App\Models\TaskCompletion;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\Notifications\DigestEligibility;
use App\Services\SafeHtml;
use App\Support\DateDisplay;
use App\Support\TaskDescriptionTeaser;
use App\Support\TaskWeblinks;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Resolves open / assigned tasks for school UX and GET /api/me/tasks.
 */
class TaskQueryService
{
    public function __construct(
        private UserAuthorization $auth,
        private TaskCompletionService $completions,
        private SafeHtml $safeHtml,
    ) {}

    /**
     * Open instances the user may complete and still needs to act on.
     *
     * @return Collection<int, TaskInstance>
     */
    public function myCompletableTasks(User $user): Collection
    {
        if ($user->is_disabled) {
            return collect();
        }

        $assignments = $this->auth->activeAssignments($user);
        if ($assignments->isEmpty() && ! $user->is_district_manager) {
            return collect();
        }

        $roleSchoolPairs = [];
        $districtRoleIds = [];

        foreach ($assignments as $assignment) {
            $role = $assignment->role;
            if (! $role || ! $role->can_complete_own) {
                continue;
            }

            if ($role->scope === 'district') {
                $districtRoleIds[] = (int) $role->id;
            } elseif ($assignment->school_id !== null) {
                $roleSchoolPairs[] = [
                    'role_id' => (int) $role->id,
                    'school_id' => (int) $assignment->school_id,
                ];
            }
        }

        if ($roleSchoolPairs === [] && $districtRoleIds === []) {
            return collect();
        }

        $query = TaskInstance::query()
            ->with(['school', 'targetRole', 'completions.completedBy', 'definition'])
            ->where('instance_status', 'open')
            ->where(function ($q) use ($roleSchoolPairs, $districtRoleIds): void {
                foreach ($roleSchoolPairs as $pair) {
                    $q->orWhere(function ($inner) use ($pair): void {
                        $inner->where('target_role_id', $pair['role_id'])
                            ->where('school_id', $pair['school_id']);
                    });
                }

                if ($districtRoleIds !== []) {
                    $q->orWhereIn('target_role_id', array_unique($districtRoleIds));
                }
            })
            ->orderBy('due_date')
            ->orderBy('id');

        return $query->get()->filter(function (TaskInstance $instance) use ($user) {
            if (! $this->auth->canCompleteInstance($user, $instance)) {
                return false;
            }

            if ($instance->completion_mode === 'school') {
                return true;
            }

            $progress = $this->completions->individualProgress($instance, $user);

            return ! $progress['done_for_user'];
        })->values();
    }

    /**
     * Completed work the user can see on My tasks / history (and reopen when allowed).
     *
     * @return Collection<int, TaskInstance>
     */
    public function myCompletedTasks(User $user): Collection
    {
        if ($user->is_disabled) {
            return collect();
        }

        $assignments = $this->auth->activeAssignments($user);
        if ($assignments->isEmpty() && ! $user->is_district_manager) {
            return collect();
        }

        $roleSchoolPairs = [];
        $districtRoleIds = [];

        foreach ($assignments as $assignment) {
            $role = $assignment->role;
            if (! $role || ! $role->can_complete_own) {
                continue;
            }

            if ($role->scope === 'district') {
                $districtRoleIds[] = (int) $role->id;
            } elseif ($assignment->school_id !== null) {
                $roleSchoolPairs[] = [
                    'role_id' => (int) $role->id,
                    'school_id' => (int) $assignment->school_id,
                ];
            }
        }

        if ($roleSchoolPairs === [] && $districtRoleIds === [] && ! $user->is_district_manager) {
            return collect();
        }

        $query = TaskInstance::query()
            ->with(['school', 'targetRole', 'completions.completedBy', 'definition'])
            ->whereIn('instance_status', ['open', 'completed'])
            ->orderByDesc('completed_on')
            ->orderByDesc('id');

        if (! $user->is_district_manager) {
            $query->where(function ($q) use ($roleSchoolPairs, $districtRoleIds): void {
                foreach ($roleSchoolPairs as $pair) {
                    $q->orWhere(function ($inner) use ($pair): void {
                        $inner->where('target_role_id', $pair['role_id'])
                            ->where('school_id', $pair['school_id']);
                    });
                }

                if ($districtRoleIds !== []) {
                    $q->orWhereIn('target_role_id', array_unique($districtRoleIds));
                }
            });
        }

        return $query->get()->filter(function (TaskInstance $instance) use ($user) {
            if ($instance->completion_mode === 'school') {
                return $instance->instance_status === 'completed'
                    && ($user->is_district_manager
                        || $this->auth->hasMatchingTargetAssignment($user, $instance, requireCompleteOwn: true));
            }

            $progress = $this->completions->individualProgress($instance, $user);

            return $progress['done_for_user']
                || ($user->is_district_manager && $instance->completions->isNotEmpty()
                    && ($instance->instance_status === 'completed' || $progress['completed'] > 0));
        })->values();
    }

    /**
     * All instances for schools the user may view (status board).
     *
     * @return Collection<int, TaskInstance>
     */
    public function schoolStatusTasks(User $user, ?int $schoolId = null): Collection
    {
        if (! $this->auth->canViewSchoolStatus($user, $schoolId)) {
            return collect();
        }

        $query = TaskInstance::query()
            ->with(['school', 'targetRole', 'completions.completedBy', 'definition'])
            ->whereIn('instance_status', ['open', 'completed'])
            ->orderBy('due_date')
            ->orderBy('id');

        if ($user->seesAllSchools()) {
            if ($schoolId !== null) {
                $query->where('school_id', $schoolId);
            }
        } else {
            $caps = $this->auth->capabilities($user);
            $allowed = $caps['school_ids_view'];
            if ($schoolId !== null) {
                if (! in_array($schoolId, $allowed, true)) {
                    return collect();
                }
                $query->where('school_id', $schoolId);
            } else {
                $query->whereIn('school_id', $allowed);
            }
        }

        return $query->get();
    }

    /**
     * Open tasks at schools where the user holds an active school-scoped
     * school-status role, excluding tasks they are assigned to complete
     * (digest “school status” section). District-wide visibility does not qualify.
     *
     * @return Collection<int, TaskInstance>
     */
    public function digestSchoolStatusTasks(User $user, CarbonInterface $today): Collection
    {
        $eligibility = app(DigestEligibility::class);

        return $this->digestSchoolStatusOpenTasks($user)
            ->filter(function (TaskInstance $instance) use ($today, $eligibility) {
                return $instance->due_date && $eligibility->isEligible($instance->due_date, $today);
            })
            ->values();
    }

    /**
     * Open other-role tasks at schools covered by the user's school-scoped
     * school-status assignments, without the digest due-date window.
     *
     * @return Collection<int, TaskInstance>
     */
    public function digestSchoolStatusOpenTasks(User $user): Collection
    {
        if ($user->is_disabled) {
            return collect();
        }

        $schoolIds = $this->digestSchoolStatusSchoolIds($user);
        if ($schoolIds === []) {
            return collect();
        }

        return TaskInstance::query()
            ->with(['school', 'targetRole', 'completions.completedBy', 'definition'])
            ->where('instance_status', 'open')
            ->whereIn('school_id', $schoolIds)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (TaskInstance $instance) => ! $this->auth->canCompleteInstance($user, $instance))
            ->values();
    }

    /**
     * School ids from active school-scoped roles that may view school status.
     *
     * @return list<int>
     */
    public function digestSchoolStatusSchoolIds(User $user): array
    {
        $schoolIds = [];

        foreach ($this->auth->activeAssignments($user) as $assignment) {
            $role = $assignment->role;
            if (! $role || $role->scope !== 'school' || ! $role->can_view_school_status) {
                continue;
            }

            if ($assignment->school_id === null) {
                continue;
            }

            $schoolIds[] = (int) $assignment->school_id;
        }

        return array_values(array_unique($schoolIds));
    }

    /**
     * API / Blade payload row for a task instance.
     *
     * @return array<string, mixed>
     */
    public function serializeForUser(TaskInstance $instance, User $user): array
    {
        $display = TaskDisplayStatus::for($instance);
        $progress = $instance->completion_mode === 'individual'
            ? $this->completions->individualProgress($instance, $user)
            : null;

        $definition = $instance->relationLoaded('definition')
            ? $instance->definition
            : $instance->definition()->first();

        $descriptionHtml = $this->safeHtml->sanitize($definition?->description);

        return [
            'id' => $instance->id,
            'title' => $instance->title_snapshot,
            'description_html' => $descriptionHtml,
            'description_teaser' => TaskDescriptionTeaser::fromHtml($descriptionHtml),
            'weblinks' => TaskWeblinks::forDisplay($definition),
            'due_date' => DateDisplay::format($instance->due_date),
            'period_key' => $instance->period_key,
            'completion_mode' => $instance->completion_mode,
            'origin' => $instance->origin,
            'status' => $instance->instance_status,
            'display_status' => $display,
            'is_past_due' => $display === TaskDisplayStatus::PAST_DUE,
            'is_due_soon' => $display === TaskDisplayStatus::DUE_SOON,
            'can_complete' => $this->auth->canCompleteInstance($user, $instance)
                && ($progress === null || ! $progress['done_for_user']),
            'can_reopen' => $this->auth->canReopenInstance($user, $instance),
            'can_edit' => $this->auth->canMutateInstance($user, $instance),
            'progress' => $progress,
            'completed_by' => $this->completedByLabel($instance),
            'school' => $instance->school ? [
                'id' => $instance->school->id,
                'name' => $instance->school->name,
                'code' => $instance->school->code,
            ] : null,
            'target_role' => $instance->targetRole ? [
                'id' => $instance->targetRole->id,
                'name' => $instance->targetRole->name,
            ] : null,
        ];
    }

    private function completedByLabel(TaskInstance $instance): string
    {
        $instance->loadMissing('completions.completedBy');

        return $instance->completions
            ->map(fn (TaskCompletion $completion) => $completion->completedByDisplayName())
            ->filter(fn (string $name) => $name !== '')
            ->unique()
            ->values()
            ->implode(', ');
    }
}
