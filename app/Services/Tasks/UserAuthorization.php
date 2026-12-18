<?php

namespace App\Services\Tasks;

use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Illuminate\Support\Collection;

/**
 * Session capabilities = District Admin ∪ union of active role flags / school scopes.
 */
class UserAuthorization
{
    /**
     * @return array{
     *     is_district_manager: bool,
     *     is_district_admin: bool,
     *     is_district_view: bool,
     *     can_view_district_admin: bool,
     *     can_edit_district_admin: bool,
     *     can_assign_district_admin: bool,
     *     can_complete_own: bool,
     *     can_view_school_status: bool,
     *     can_create_school_tasks: bool,
     *     school_ids_complete: list<int>,
     *     school_ids_view: list<int>,
     *     school_ids_create: list<int>,
     *     role_ids: list<int>
     * }
     */
    public function capabilities(User $user): array
    {
        $assignments = $this->activeAssignments($user);

        $canComplete = $user->is_district_manager;
        $canView = $user->seesAllSchools();
        $canCreate = $user->is_district_manager;
        $schoolIdsComplete = [];
        $schoolIdsView = [];
        $schoolIdsCreate = [];
        $roleIds = [];

        foreach ($assignments as $assignment) {
            $role = $assignment->role;
            if (! $role || ! $role->is_active) {
                continue;
            }

            $roleIds[] = (int) $role->id;
            $schoolId = $assignment->school_id !== null ? (int) $assignment->school_id : null;

            if ($role->can_complete_own) {
                $canComplete = true;
                if ($schoolId !== null) {
                    $schoolIdsComplete[] = $schoolId;
                }
            }

            if ($role->can_view_school_status) {
                $canView = true;
                if ($schoolId !== null) {
                    $schoolIdsView[] = $schoolId;
                }
            }

            if ($role->can_create_school_tasks) {
                $canCreate = true;
                if ($schoolId !== null) {
                    $schoolIdsCreate[] = $schoolId;
                }
            }
        }

        return [
            'is_district_manager' => (bool) $user->is_district_manager,
            'is_district_admin' => (bool) $user->is_district_admin,
            'is_district_view' => (bool) $user->is_district_view,
            'can_view_district_admin' => $user->canViewDistrictAdmin(),
            'can_edit_district_admin' => $user->canEditDistrictAdmin(),
            'can_assign_district_admin' => $user->canAssignDistrictAdmin(),
            'can_complete_own' => $canComplete,
            'can_view_school_status' => $canView,
            'can_create_school_tasks' => $canCreate,
            'school_ids_complete' => array_values(array_unique($schoolIdsComplete)),
            'school_ids_view' => array_values(array_unique($schoolIdsView)),
            'school_ids_create' => array_values(array_unique($schoolIdsCreate)),
            'role_ids' => array_values(array_unique($roleIds)),
        ];
    }

    /**
     * @return Collection<int, UserRoleAssignment>
     */
    public function activeAssignments(User $user): Collection
    {
        return $user->roleAssignments()
            ->with('role')
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('is_active', true))
            ->get();
    }

    public function canViewInstance(User $user, TaskInstance $instance): bool
    {
        if ($user->is_disabled) {
            return false;
        }

        if ($user->seesAllSchools()) {
            return true;
        }

        if ($instance->school_id && $this->canViewSchoolStatus($user, (int) $instance->school_id)) {
            return true;
        }

        return $this->hasMatchingTargetAssignment($user, $instance, requireCompleteOwn: false);
    }

    public function canCompleteInstance(User $user, TaskInstance $instance): bool
    {
        if ($user->is_disabled) {
            return false;
        }

        if ($instance->instance_status !== 'open') {
            return false;
        }

        if ($user->is_district_manager) {
            return true;
        }

        return $this->hasMatchingTargetAssignment($user, $instance, requireCompleteOwn: true);
    }

    /**
     * Whether the user may mark a completion as not completed (reopen).
     */
    public function canReopenInstance(User $user, TaskInstance $instance): bool
    {
        if ($user->is_disabled) {
            return false;
        }

        if ($instance->instance_status === 'cancelled') {
            return false;
        }

        $completions = $instance->relationLoaded('completions')
            ? $instance->completions
            : $instance->completions()->get();

        if ($instance->completion_mode === 'school') {
            $hasSchoolCompletion = $completions->contains(
                fn ($completion) => $completion->assignee_id === null
            );

            if (! $hasSchoolCompletion) {
                return false;
            }

            if ($user->is_district_manager) {
                return true;
            }

            return $this->hasMatchingTargetAssignment($user, $instance, requireCompleteOwn: true);
        }

        $hasOwnCompletion = $completions->contains(
            fn ($completion) => (int) $completion->assignee_id === (int) $user->id
        );

        if ($user->is_district_manager) {
            return $hasOwnCompletion || $completions->isNotEmpty();
        }

        return $hasOwnCompletion
            && $this->hasMatchingTargetAssignment($user, $instance, requireCompleteOwn: true);
    }

    public function canViewSchoolStatus(User $user, ?int $schoolId = null): bool
    {
        if ($user->seesAllSchools()) {
            return true;
        }

        $caps = $this->capabilities($user);
        if (! $caps['can_view_school_status']) {
            return false;
        }

        if ($schoolId === null) {
            return $caps['school_ids_view'] !== [];
        }

        return in_array($schoolId, $caps['school_ids_view'], true);
    }

    public function canCreateSchoolTasks(User $user, int $schoolId): bool
    {
        if ($user->is_district_manager) {
            return true;
        }

        $caps = $this->capabilities($user);

        return $caps['can_create_school_tasks']
            && in_array($schoolId, $caps['school_ids_create'], true);
    }

    /**
     * School creators may edit/delete school-origin only; never district-origin.
     */
    public function canMutateDefinition(User $user, TaskDefinition $definition): bool
    {
        if ($user->is_district_manager) {
            return true;
        }

        if ($definition->origin === 'district') {
            return false;
        }

        $schoolId = $definition->created_at_school_id;
        if ($schoolId === null) {
            return false;
        }

        return $this->canCreateSchoolTasks($user, (int) $schoolId);
    }

    public function canMutateInstance(User $user, TaskInstance $instance): bool
    {
        if ($user->is_district_manager) {
            return true;
        }

        if ($instance->origin === 'district') {
            return false;
        }

        return $this->canCreateSchoolTasks($user, (int) $instance->school_id);
    }

    /**
     * Active assignment matching the instance target role at the instance school
     * (or district-scoped role with no school_id).
     */
    public function hasMatchingTargetAssignment(
        User $user,
        TaskInstance $instance,
        bool $requireCompleteOwn = false,
    ): bool {
        foreach ($this->activeAssignments($user) as $assignment) {
            $role = $assignment->role;
            if (! $role || (int) $role->id !== (int) $instance->target_role_id) {
                continue;
            }

            if ($requireCompleteOwn && ! $role->can_complete_own) {
                continue;
            }

            if ($role->scope === 'district') {
                if ($assignment->school_id === null) {
                    return true;
                }

                continue;
            }

            if ((int) $assignment->school_id === (int) $instance->school_id) {
                return true;
            }
        }

        return false;
    }
}
