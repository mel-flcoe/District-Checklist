<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TaskInstance;
use App\Models\User;
use App\Services\Tasks\TaskQueryService;
use App\Services\Tasks\UserAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * SharePoint Option B contract: SPFx → GET /api/me/tasks with Bearer JWT.
 * Authorization mirrors school UX rules; never accept a client-supplied user id.
 */
class MeTasksController extends Controller
{
    public function __invoke(
        Request $request,
        TaskQueryService $tasks,
        UserAuthorization $auth,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->attributes->get('dc_user') ?? $request->user();

        $payload = $tasks->myCompletableTasks($user)
            ->map(fn (TaskInstance $instance) => $tasks->serializeForUser($instance, $user))
            ->values();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'display_name' => $user->display_name,
                'title' => $user->title,
                'is_district_manager' => $user->is_district_manager,
                'is_district_admin' => $user->is_district_admin,
                'capabilities' => $auth->capabilities($user),
            ],
            'tasks' => $payload,
            'meta' => [
                'contract' => 'GET /api/me/tasks',
                'timezone' => 'America/New_York',
                'due_soon_days' => 7,
            ],
        ]);
    }
}
