<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\School;
use App\Services\Branding;
use App\Services\Tasks\TaskDefinitionService;
use App\Services\Tasks\UserAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SchoolTaskController extends Controller
{
    public function create(
        Branding $branding,
        UserAuthorization $auth,
    ): View {
        $user = auth()->user();
        $caps = $auth->capabilities($user);

        if (! $caps['can_create_school_tasks'] && ! $user->seesAllSchools()) {
            throw new HttpException(403, 'Your role cannot create school tasks.');
        }

        $schoolIds = $user->seesAllSchools()
            ? School::query()->active()->orderBy('sort_order')->orderBy('name')->pluck('id')->all()
            : $caps['school_ids_create'];

        $schools = School::query()
            ->whereIn('id', $schoolIds)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $roles = Role::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('school.create-task', [
            'branding' => $branding,
            'schools' => $schools,
            'roles' => $roles,
            'capabilities' => $caps,
        ]);
    }

    public function store(
        Request $request,
        TaskDefinitionService $definitions,
        UserAuthorization $auth,
    ): RedirectResponse {
        $user = $request->user();
        if ($user?->is_district_view && ! $user->is_district_admin) {
            $caps = $auth->capabilities($user);
            $schoolId = (int) $request->input('created_at_school_id');
            if (! $caps['can_create_school_tasks'] || ! in_array($schoolId, $caps['school_ids_create'], true)) {
                throw new HttpException(403, 'District View cannot create school tasks.');
            }
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'created_at_school_id' => ['required', 'integer', 'exists:dc_school,id'],
            'target_role_id' => ['required', 'integer', 'exists:dc_role,id'],
            'completion_mode' => ['required', 'in:school,individual'],
            'anchor_due_date' => ['required', 'date'],
            'recurrence' => ['required', 'in:none,monthly,yearly'],
            'recurrence_end_date' => ['nullable', 'date', 'after_or_equal:anchor_due_date'],
            'horizon_months' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        $definitions->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'origin' => 'school',
            'created_at_school_id' => (int) $validated['created_at_school_id'],
            'target_role_id' => (int) $validated['target_role_id'],
            'completion_mode' => $validated['completion_mode'],
            'school_target_mode' => 'selected_schools',
            'school_ids' => [(int) $validated['created_at_school_id']],
            'anchor_due_date' => $validated['anchor_due_date'],
            'recurrence' => $validated['recurrence'],
            'recurrence_end_date' => $validated['recurrence_end_date'] ?? null,
            'horizon_months' => (int) ($validated['horizon_months'] ?? 3),
        ], $request->user());

        return redirect()
            ->route('school.my-tasks')
            ->with('status', 'School task created and instances materialized.');
    }
}
