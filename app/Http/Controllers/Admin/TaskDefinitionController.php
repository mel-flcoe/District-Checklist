<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\TaskInstance;
use App\Services\Branding;
use App\Services\Tasks\TaskDefinitionService;
use App\Services\Tasks\TaskInstanceClearService;
use App\Support\HttpsUrl;
use App\Support\ManagedSchoolFilter;
use App\Support\ShowInactive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TaskDefinitionController extends Controller
{
    public function index(Request $request, Branding $branding): View
    {
        $showInactive = ShowInactive::fromRequest($request);

        $definitions = TaskDefinition::query()
            ->with(['targetRole', 'createdAtSchool', 'schools'])
            ->when(! $showInactive, fn ($query) => $query->where('is_active', true))
            ->orderByDesc('id')
            ->get();

        return view('admin.tasks.index', [
            'branding' => $branding,
            'definitions' => $definitions,
            'showInactive' => $showInactive,
        ]);
    }

    public function create(Request $request, Branding $branding): View
    {
        $managedOnly = ManagedSchoolFilter::fromRequest($request, $request->user());

        return view('admin.tasks.form', [
            'branding' => $branding,
            'definition' => new TaskDefinition([
                'origin' => 'district',
                'completion_mode' => 'school',
                'school_target_mode' => 'all_schools',
                'recurrence' => 'none',
                'horizon_months' => 12,
                'is_active' => true,
            ]),
            'roles' => Role::query()->where('is_active', true)->orderBy('name')->get(),
            'schools' => School::query()
                ->active()
                ->orderedByName()
                ->get(),
            'selectedSchoolIds' => [],
            'mode' => 'create',
            'managedOnly' => $managedOnly,
            'canFilterManagedSchools' => $request->user()?->managesSchools() ?? false,
            'managedSchoolIds' => $request->user()?->managedSchools()->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [],
        ]);
    }

    public function store(Request $request, TaskDefinitionService $definitions): RedirectResponse
    {
        $validated = $this->validated($request);

        $definitions->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'weblink1_name' => $validated['weblink1_name'] ?? null,
            'weblink1_url' => $validated['weblink1_url'] ?? null,
            'weblink2_name' => $validated['weblink2_name'] ?? null,
            'weblink2_url' => $validated['weblink2_url'] ?? null,
            'origin' => 'district',
            'target_role_id' => (int) $validated['target_role_id'],
            'completion_mode' => $validated['completion_mode'],
            'school_target_mode' => $validated['school_target_mode'],
            'school_ids' => $validated['school_ids'] ?? [],
            'anchor_due_date' => $validated['anchor_due_date'],
            'recurrence' => $validated['recurrence'],
            'recurrence_end_date' => $validated['recurrence_end_date'] ?? null,
            'horizon_months' => (int) ($validated['horizon_months'] ?? 12),
            'is_active' => $request->boolean('is_active'),
        ], $request->user());

        return redirect()
            ->route('admin.tasks.index')
            ->with('status', 'District task created and instances materialized.');
    }

    public function edit(Request $request, Branding $branding, TaskDefinition $task): View
    {
        $task->load('schools');
        $managedOnly = ManagedSchoolFilter::fromRequest($request, $request->user());
        $selectedSchoolIds = $task->schools->pluck('id')->map(fn ($id) => (int) $id)->all();
        $instanceSchools = School::query()
            ->whereIn(
                'id',
                TaskInstance::query()
                    ->where('task_definition_id', $task->id)
                    ->whereNotNull('school_id')
                    ->distinct()
                    ->pluck('school_id'),
            )
            ->orderedByName()
            ->get();

        return view('admin.tasks.form', [
            'branding' => $branding,
            'definition' => $task,
            'roles' => Role::query()->orderBy('name')->get(),
            'schools' => School::query()->orderedByName()->get(),
            'selectedSchoolIds' => $selectedSchoolIds,
            'mode' => 'edit',
            'managedOnly' => $managedOnly,
            'canFilterManagedSchools' => $request->user()?->managesSchools() ?? false,
            'managedSchoolIds' => $request->user()?->managedSchools()->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [],
            'instanceSchools' => $instanceSchools,
            'instanceCounts' => [
                'open' => TaskInstance::query()
                    ->where('task_definition_id', $task->id)
                    ->where('instance_status', 'open')
                    ->count(),
                'completed' => TaskInstance::query()
                    ->where('task_definition_id', $task->id)
                    ->where('instance_status', 'completed')
                    ->count(),
            ],
        ]);
    }

    public function clearInstances(
        Request $request,
        TaskDefinition $task,
        TaskInstanceClearService $clearService,
    ): RedirectResponse {
        $validated = $request->validate([
            'school_scope' => ['required', 'in:all,selected'],
            'school_ids' => ['nullable', 'array'],
            'school_ids.*' => ['integer', 'exists:dc_school,id'],
            'instance_status_scope' => ['required', 'in:open,completed,both'],
            'delete_mode' => ['required', 'in:soft,hard'],
            'confirm_title' => ['required', 'string'],
            'confirmed' => ['accepted'],
        ]);

        if (trim($validated['confirm_title']) !== $task->title) {
            return redirect()
                ->back()
                ->withErrors(['confirm_title' => 'Type the exact task title to confirm.'])
                ->withInput();
        }

        $statuses = match ($validated['instance_status_scope']) {
            'open' => ['open'],
            'completed' => ['completed'],
            default => ['open', 'completed'],
        };

        $schoolIds = $validated['school_scope'] === 'all'
            ? null
            : array_map('intval', $validated['school_ids'] ?? []);

        if ($validated['school_scope'] === 'selected' && $schoolIds === []) {
            return redirect()
                ->back()
                ->withErrors(['school_ids' => 'Select at least one school.'])
                ->withInput();
        }

        $result = $clearService->clear(
            $task,
            $request->user(),
            $validated['delete_mode'],
            $statuses,
            $schoolIds,
        );

        $verb = $result['mode'] === 'hard' ? 'Hard-deleted' : 'Soft-cleared';

        return redirect()
            ->route('admin.tasks.edit', $task)
            ->with('status', "{$verb} {$result['affected']} task instance(s).");
    }

    public function update(
        Request $request,
        TaskDefinition $task,
        TaskDefinitionService $definitions,
    ): RedirectResponse {
        $validated = $this->validated($request, requireFutureAnchor: false);

        $definitions->update($task, [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'weblink1_name' => $validated['weblink1_name'] ?? null,
            'weblink1_url' => $validated['weblink1_url'] ?? null,
            'weblink2_name' => $validated['weblink2_name'] ?? null,
            'weblink2_url' => $validated['weblink2_url'] ?? null,
            'target_role_id' => (int) $validated['target_role_id'],
            'completion_mode' => $validated['completion_mode'],
            'school_target_mode' => $validated['school_target_mode'],
            'school_ids' => $validated['school_ids'] ?? [],
            'anchor_due_date' => $validated['anchor_due_date'],
            'recurrence' => $validated['recurrence'],
            'recurrence_end_date' => $validated['recurrence_end_date'] ?? null,
            'horizon_months' => (int) ($validated['horizon_months'] ?? 12),
            'is_active' => $request->boolean('is_active'),
        ], $request->user());

        return redirect()
            ->route('admin.tasks.index')
            ->with('status', 'Task definition updated.');
    }

    public function destroy(TaskDefinition $task, TaskDefinitionService $definitions): RedirectResponse
    {
        $definitions->deactivate($task, auth()->user());

        return redirect()
            ->route('admin.tasks.index')
            ->with('status', 'Task definition deactivated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $requireFutureAnchor = true): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'weblink1_name' => ['nullable', 'string', 'max:200'],
            'weblink1_url' => ['nullable', 'string', 'max:2000', new HttpsUrl],
            'weblink2_name' => ['nullable', 'string', 'max:200'],
            'weblink2_url' => ['nullable', 'string', 'max:2000', new HttpsUrl],
            'target_role_id' => ['required', 'integer', 'exists:dc_role,id'],
            'completion_mode' => ['required', 'in:school,individual'],
            'school_target_mode' => ['required', 'in:all_schools,selected_schools'],
            'school_ids' => ['nullable', 'array'],
            'school_ids.*' => ['integer', 'exists:dc_school,id'],
            'anchor_due_date' => ['required', 'date'],
            'recurrence' => ['required', 'in:none,monthly,yearly'],
            'recurrence_end_date' => ['nullable', 'date', 'after_or_equal:anchor_due_date'],
            'horizon_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'is_active' => ['sometimes', 'boolean'],
        ];

        // Keep HTTP-layer future check on create; service re-validates on change.
        if ($requireFutureAnchor) {
            $rules['anchor_due_date'][] = 'after:today';
        }

        $validated = $request->validate($rules);

        if (($validated['recurrence'] ?? '') === 'none') {
            $validated['recurrence_end_date'] = null;
        }

        return $validated;
    }
}
