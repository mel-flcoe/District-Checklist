<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\TaskInstance;
use App\Services\Branding;
use App\Services\Tasks\TaskCompletionService;
use App\Services\Tasks\TaskQueryService;
use App\Services\Tasks\UserAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MyTasksController extends Controller
{
    public function index(
        Branding $branding,
        TaskQueryService $tasks,
        UserAuthorization $auth,
    ): View {
        $user = auth()->user();
        $open = $tasks->myCompletableTasks($user)
            ->map(fn (TaskInstance $instance) => $tasks->serializeForUser($instance, $user));
        $completed = $tasks->myCompletedTasks($user)
            ->map(fn (TaskInstance $instance) => $tasks->serializeForUser($instance, $user));

        return view('school.my-tasks', [
            'branding' => $branding,
            'tasks' => $open,
            'completedTasks' => $completed,
            'capabilities' => $auth->capabilities($user),
        ]);
    }

    public function show(
        TaskInstance $taskInstance,
        Branding $branding,
        TaskQueryService $tasks,
        UserAuthorization $auth,
    ): View {
        $user = auth()->user();

        if (! $auth->canViewInstance($user, $taskInstance)) {
            throw new HttpException(403, 'You cannot view this task.');
        }

        $taskInstance->load(['school', 'targetRole', 'definition', 'completions.completedBy']);

        return view('school.task-show', [
            'branding' => $branding,
            'task' => $tasks->serializeForUser($taskInstance, $user),
            'capabilities' => $auth->capabilities($user),
        ]);
    }

    public function complete(
        Request $request,
        TaskInstance $taskInstance,
        TaskCompletionService $completions,
    ): RedirectResponse {
        $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirmed' => ['accepted'],
        ]);

        $completions->complete($taskInstance, $request->user(), $request->input('notes'));

        return redirect()
            ->back(fallback: route('school.my-tasks'))
            ->with('status', 'Task marked complete.');
    }

    public function reopen(
        Request $request,
        TaskInstance $taskInstance,
        TaskCompletionService $completions,
    ): RedirectResponse {
        $request->validate([
            'confirmed' => ['accepted'],
        ]);

        $completions->reopen($taskInstance, $request->user());

        return redirect()
            ->back(fallback: route('school.my-tasks'))
            ->with('status', 'Task marked not completed.');
    }
}
