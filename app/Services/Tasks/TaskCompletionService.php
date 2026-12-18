<?php

namespace App\Services\Tasks;

use App\Models\TaskCompletion;
use App\Models\TaskInstance;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskCompletionService
{
    public function __construct(private UserAuthorization $auth) {}

    /**
     * Record a completion. School mode clears the instance; individual is per assignee.
     */
    public function complete(TaskInstance $instance, User $actor, ?string $notes = null): TaskCompletion
    {
        if ($instance->instance_status === 'cancelled') {
            throw ValidationException::withMessages(['task' => 'This task was cancelled.']);
        }

        return DB::transaction(function () use ($instance, $actor, $notes) {
            $locked = TaskInstance::query()->whereKey($instance->id)->lockForUpdate()->firstOrFail();

            // Idempotent: return existing completion before authz on already-cleared work.
            if ($locked->completion_mode === 'school') {
                $existing = TaskCompletion::query()
                    ->where('task_instance_id', $locked->id)
                    ->whereNull('assignee_id')
                    ->first();
                if ($existing) {
                    return $existing;
                }
            } else {
                $existing = TaskCompletion::query()
                    ->where('task_instance_id', $locked->id)
                    ->where('assignee_id', $actor->id)
                    ->first();
                if ($existing) {
                    return $existing;
                }
            }

            if (! $this->auth->canCompleteInstance($actor, $locked)) {
                throw ValidationException::withMessages(['task' => 'You are not allowed to complete this task.']);
            }

            if ($locked->completion_mode === 'school') {
                return $this->completeSchoolMode($locked, $actor, $notes);
            }

            return $this->completeIndividualMode($locked, $actor, $notes);
        });
    }

    /**
     * Remove completion(s) so the instance returns to the open queue.
     * School mode clears the school completion; individual clears the actor's row
     * (district managers without their own row clear all individual completions).
     */
    public function reopen(TaskInstance $instance, User $actor): TaskInstance
    {
        if ($instance->instance_status === 'cancelled') {
            throw ValidationException::withMessages(['task' => 'This task was cancelled.']);
        }

        return DB::transaction(function () use ($instance, $actor) {
            $locked = TaskInstance::query()
                ->with('completions')
                ->whereKey($instance->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->auth->canReopenInstance($actor, $locked)) {
                throw ValidationException::withMessages(['task' => 'You are not allowed to reopen this task.']);
            }

            if ($locked->completion_mode === 'school') {
                TaskCompletion::query()
                    ->where('task_instance_id', $locked->id)
                    ->whereNull('assignee_id')
                    ->delete();
            } elseif ($actor->is_district_manager
                && ! $locked->completions->contains(
                    fn (TaskCompletion $completion) => (int) $completion->assignee_id === (int) $actor->id
                )) {
                TaskCompletion::query()
                    ->where('task_instance_id', $locked->id)
                    ->whereNotNull('assignee_id')
                    ->delete();
            } else {
                TaskCompletion::query()
                    ->where('task_instance_id', $locked->id)
                    ->where('assignee_id', $actor->id)
                    ->delete();
            }

            return $this->recalculateStatus($locked);
        });
    }

    /**
     * Active users assigned the target role for this instance (individual mode).
     *
     * @return Collection<int, User>
     */
    public function requiredAssignees(TaskInstance $instance): Collection
    {
        $role = $instance->targetRole;
        if (! $role || ! $role->is_active) {
            return collect();
        }

        $query = UserRoleAssignment::query()
            ->with('user')
            ->where('role_id', $instance->target_role_id)
            ->where('is_active', true)
            ->whereHas('user', fn ($q) => $q->where('is_disabled', false));

        if ($role->scope === 'district') {
            $query->whereNull('school_id');
        } else {
            $query->where('school_id', $instance->school_id);
        }

        return $query->get()
            ->map(fn (UserRoleAssignment $a) => $a->user)
            ->filter()
            ->unique('id')
            ->values();
    }

    public function recalculateStatus(TaskInstance $instance): TaskInstance
    {
        $instance->refresh();

        if ($instance->instance_status === 'cancelled') {
            return $instance;
        }

        if ($instance->completion_mode === 'school') {
            $done = $instance->completions()->whereNull('assignee_id')->exists();
            $instance->instance_status = $done ? 'completed' : 'open';
            $instance->completed_on = $done
                ? ($instance->completions()->whereNull('assignee_id')->value('completed_on') ?? now())
                : null;
            $instance->save();

            return $instance;
        }

        $requiredIds = $this->requiredAssignees($instance)->pluck('id')->all();
        if ($requiredIds === []) {
            // No assignees yet — leave open.
            $instance->instance_status = 'open';
            $instance->completed_on = null;
            $instance->save();

            return $instance;
        }

        $completedIds = $instance->completions()
            ->whereNotNull('assignee_id')
            ->pluck('assignee_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allDone = collect($requiredIds)->every(fn (int $id) => in_array($id, $completedIds, true));

        $instance->instance_status = $allDone ? 'completed' : 'open';
        $instance->completed_on = $allDone ? now() : null;
        $instance->save();

        return $instance;
    }

    /**
     * Progress for individual mode: completed count / required count.
     *
     * @return array{completed: int, required: int, done_for_user: bool}
     */
    public function individualProgress(TaskInstance $instance, ?User $user = null): array
    {
        $required = $this->requiredAssignees($instance);
        $completedIds = $instance->completions()
            ->whereNotNull('assignee_id')
            ->pluck('assignee_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $doneForUser = $user !== null && in_array((int) $user->id, $completedIds, true);

        return [
            'completed' => $required->filter(fn (User $u) => in_array((int) $u->id, $completedIds, true))->count(),
            'required' => $required->count(),
            'done_for_user' => $doneForUser,
        ];
    }

    private function completeSchoolMode(TaskInstance $instance, User $actor, ?string $notes): TaskCompletion
    {
        $existing = TaskCompletion::query()
            ->where('task_instance_id', $instance->id)
            ->whereNull('assignee_id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $completion = TaskCompletion::query()->create([
            'task_instance_id' => $instance->id,
            'completion_mode' => 'school',
            'assignee_id' => null,
            'completed_by_id' => $actor->id,
            'completed_on' => now(),
            'notes' => $notes,
        ]);

        $instance->instance_status = 'completed';
        $instance->completed_on = $completion->completed_on;
        $instance->save();

        return $completion;
    }

    private function completeIndividualMode(TaskInstance $instance, User $actor, ?string $notes): TaskCompletion
    {
        if (! $this->auth->hasMatchingTargetAssignment($actor, $instance, requireCompleteOwn: true)
            && ! $actor->is_district_manager) {
            throw ValidationException::withMessages(['task' => 'You are not an assignee for this task.']);
        }

        // District admins completing on behalf still record themselves as assignee when they hold the role;
        // otherwise they complete as the acting user (assignee = actor) for audit simplicity.
        $assigneeId = (int) $actor->id;

        $existing = TaskCompletion::query()
            ->where('task_instance_id', $instance->id)
            ->where('assignee_id', $assigneeId)
            ->first();

        if ($existing) {
            return $existing;
        }

        $completion = TaskCompletion::query()->create([
            'task_instance_id' => $instance->id,
            'completion_mode' => 'individual',
            'assignee_id' => $assigneeId,
            'completed_by_id' => $actor->id,
            'completed_on' => now(),
            'notes' => $notes,
        ]);

        $this->recalculateStatus($instance);

        return $completion;
    }
}
