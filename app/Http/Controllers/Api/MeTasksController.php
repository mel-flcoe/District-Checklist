<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TaskInstance;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * SharePoint Option B contract: SPFx → GET /api/me/tasks with Bearer JWT.
 * Authorization mirrors school UX rules; never accept a client-supplied user id.
 */
class MeTasksController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('dc_user') ?? $request->user();

        // Stub payload shape for SPFx. Full filtering by role assignments / completion
        // mode lands with the task-engine phase.
        $tasks = TaskInstance::query()
            ->with(['school:id,name,code'])
            ->where('instance_status', 'open')
            ->orderBy('due_date')
            ->limit(50)
            ->get()
            ->map(fn (TaskInstance $instance) => [
                'id' => $instance->id,
                'title' => $instance->title_snapshot,
                'due_date' => optional($instance->due_date)->toDateString(),
                'period_key' => $instance->period_key,
                'completion_mode' => $instance->completion_mode,
                'origin' => $instance->origin,
                'status' => $instance->instance_status,
                'school' => $instance->school ? [
                    'id' => $instance->school->id,
                    'name' => $instance->school->name,
                    'code' => $instance->school->code,
                ] : null,
            ]);

        return response()->json([
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'display_name' => $user->display_name,
                'is_district_admin' => $user->is_district_admin,
            ],
            'tasks' => $tasks,
            'meta' => [
                'contract' => 'GET /api/me/tasks',
                'note' => 'Scaffold stub — filter to the caller\'s assigned open tasks in the task-engine phase.',
            ],
        ]);
    }
}
