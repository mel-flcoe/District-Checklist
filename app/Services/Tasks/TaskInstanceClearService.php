<?php

namespace App\Services\Tasks;

use App\Models\TaskCompletion;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskInstanceClearService
{
    /**
     * Soft-cancel or hard-delete matching instances for a district task definition.
     *
     * Soft keeps rows and completion history (instance_status = cancelled).
     * Hard deletes completion rows then instance rows.
     *
     * @param  list<int>|null  $schoolIds  null = all schools; empty rejected when selected scope
     * @param  list<string>  $statuses  subset of open, completed
     * @return array{affected: int, mode: string}
     */
    public function clear(
        TaskDefinition $definition,
        User $actor,
        string $deleteMode,
        array $statuses,
        ?array $schoolIds,
    ): array {
        if (! $actor->canEditDistrictAdmin()) {
            throw ValidationException::withMessages([
                'task' => 'Only District Managers can clear task instances.',
            ]);
        }

        if (! in_array($deleteMode, ['soft', 'hard'], true)) {
            throw ValidationException::withMessages([
                'delete_mode' => 'Delete mode must be soft or hard.',
            ]);
        }

        $statuses = array_values(array_unique(array_intersect($statuses, ['open', 'completed'])));
        if ($statuses === []) {
            throw ValidationException::withMessages([
                'instance_status_scope' => 'Choose open, completed, or both.',
            ]);
        }

        return DB::transaction(function () use ($definition, $deleteMode, $statuses, $schoolIds) {
            $query = TaskInstance::query()
                ->where('task_definition_id', $definition->id)
                ->whereIn('instance_status', $statuses);

            if ($schoolIds !== null) {
                $schoolIds = array_values(array_unique(array_map('intval', $schoolIds)));
                if ($schoolIds === []) {
                    throw ValidationException::withMessages([
                        'school_ids' => 'Select at least one school.',
                    ]);
                }
                $query->whereIn('school_id', $schoolIds);
            }

            $instances = $query->lockForUpdate()->get();
            if ($instances->isEmpty()) {
                return ['affected' => 0, 'mode' => $deleteMode];
            }

            $ids = $instances->pluck('id')->all();

            if ($deleteMode === 'soft') {
                TaskInstance::query()
                    ->whereIn('id', $ids)
                    ->update([
                        'instance_status' => 'cancelled',
                        'completed_on' => null,
                        'updated_at' => now(),
                    ]);

                return ['affected' => count($ids), 'mode' => 'soft'];
            }

            TaskCompletion::query()->whereIn('task_instance_id', $ids)->delete();
            TaskInstance::query()->whereIn('id', $ids)->delete();

            return ['affected' => count($ids), 'mode' => 'hard'];
        });
    }
}
