<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\School;
use App\Services\Branding;
use App\Services\Tasks\TaskDefinitionService;
use App\Services\Tasks\UserAuthorization;
use App\Support\HttpsUrl;
use App\Support\ManagedSchoolFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SchoolTaskController extends Controller
{
    public function create(
        Request $request,
        Branding $branding,
        UserAuthorization $auth,
    ): View {
        $user = auth()->user();
        $caps = $auth->capabilities($user);

        if (! $caps['can_create_school_tasks'] && ! $user->seesAllSchools()) {
            throw new HttpException(403, 'Your role cannot create school tasks.');
        }

        $managedOnly = ManagedSchoolFilter::fromRequest($request, $user);

        $schoolIds = $user->seesAllSchools()
            ? School::query()
                ->active()
                ->orderedByName()
                ->pluck('id')
                ->all()
            : $caps['school_ids_create'];

        $schools = School::query()
            ->whereIn('id', $schoolIds)
            ->orderedByName()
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
            'managedOnly' => $managedOnly,
            'canFilterManagedSchools' => $user->seesAllSchools() && $user->managesSchools(),
            'managedSchoolIds' => $user->managedSchools()->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ]);
    }

    public function store(
        Request $request,
        TaskDefinitionService $definitions,
    ): RedirectResponse {
        $user = $request->user();
        if ($user?->is_district_view) {
            throw new HttpException(403, 'District View cannot create school tasks.');
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'weblink1_name' => ['nullable', 'string', 'max:200'],
            'weblink1_url' => ['nullable', 'string', 'max:2000', new HttpsUrl],
            'weblink2_name' => ['nullable', 'string', 'max:200'],
            'weblink2_url' => ['nullable', 'string', 'max:2000', new HttpsUrl],
            'created_at_school_id' => ['required', 'integer', 'exists:dc_school,id'],
            'target_role_id' => ['required', 'integer', 'exists:dc_role,id'],
            'completion_mode' => ['required', 'in:school,individual'],
            'anchor_due_date' => ['required', 'date'],
            'recurrence' => ['required', 'in:none,monthly,yearly'],
            'recurrence_end_date' => ['nullable', 'date', 'after_or_equal:anchor_due_date'],
            'horizon_months' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        if (($validated['recurrence'] ?? '') === 'none') {
            $validated['recurrence_end_date'] = null;
        }

        $definitions->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'weblink1_name' => $validated['weblink1_name'] ?? null,
            'weblink1_url' => $validated['weblink1_url'] ?? null,
            'weblink2_name' => $validated['weblink2_name'] ?? null,
            'weblink2_url' => $validated['weblink2_url'] ?? null,
            'origin' => 'school',
            'created_at_school_id' => (int) $validated['created_at_school_id'],
            'target_role_id' => (int) $validated['target_role_id'],
            'completion_mode' => $validated['completion_mode'],
            'school_target_mode' => 'selected_schools',
            'school_ids' => [(int) $validated['created_at_school_id']],
            'anchor_due_date' => $validated['anchor_due_date'],
            'recurrence' => $validated['recurrence'],
            'recurrence_end_date' => $validated['recurrence_end_date'] ?? null,
            'horizon_months' => (int) ($validated['horizon_months'] ?? 12),
        ], $request->user());

        return redirect()
            ->route('school.my-tasks')
            ->with('status', 'School task created and instances materialized.');
    }
}
