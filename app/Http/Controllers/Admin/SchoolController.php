<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\User;
use App\Services\Admin\AdminDashboardService;
use App\Services\Branding;
use App\Support\ManagedSchoolFilter;
use App\Support\ShowInactive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SchoolController extends Controller
{
    public function index(Request $request, Branding $branding): View
    {
        $showInactive = ShowInactive::fromRequest($request);
        $managedOnly = ManagedSchoolFilter::fromRequest($request, $request->user());

        $schools = School::query()
            ->with('manager')
            ->when(! $showInactive, fn ($query) => $query->active())
            ->whenManagedOnly($managedOnly, $request->user())
            ->orderedByName()
            ->get();

        return view('admin.schools.index', [
            'branding' => $branding,
            'schools' => $schools,
            'showInactive' => $showInactive,
            'managedOnly' => $managedOnly,
            'canFilterManagedSchools' => $request->user()?->managesSchools() ?? false,
        ]);
    }

    public function show(
        Request $request,
        Branding $branding,
        School $school,
        AdminDashboardService $dashboard,
    ): View {
        $showInactive = ShowInactive::fromRequest($request);
        $school->load('manager');

        $assignments = $school->roleAssignments()
            ->with(['user', 'role'])
            ->when(! $showInactive, fn ($query) => $query->where('is_active', true))
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        return view('admin.schools.show', [
            'branding' => $branding,
            'school' => $school,
            'tasks' => $dashboard->schoolOpenTasks($school),
            'assignments' => $assignments,
            'showInactive' => $showInactive,
        ]);
    }

    public function create(Branding $branding): View
    {
        return view('admin.schools.form', [
            'branding' => $branding,
            'school' => new School(['is_active' => true]),
            'managers' => $this->managerCandidates(),
            'mode' => 'create',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        School::query()->create($data);

        return redirect()
            ->route('admin.schools.index')
            ->with('status', 'School created.');
    }

    public function edit(Branding $branding, School $school): View
    {
        return view('admin.schools.form', [
            'branding' => $branding,
            'school' => $school,
            'managers' => $this->managerCandidates($school),
            'mode' => 'edit',
        ]);
    }

    public function update(Request $request, School $school): RedirectResponse
    {
        $school->fill($this->validated($request, $school))->save();

        return redirect()
            ->route('admin.schools.index')
            ->with('status', 'School updated.');
    }

    /**
     * Soft-deactivate rather than hard-delete (instances/assignments reference schools).
     */
    public function destroy(School $school): RedirectResponse
    {
        $school->is_active = false;
        $school->save();

        return redirect()
            ->route('admin.schools.index')
            ->with('status', 'School deactivated.');
    }

    /**
     * @return array{name: string, code: ?string, is_active: bool, manager_user_id: ?int}
     */
    private function validated(Request $request, ?School $existing = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
            'manager_user_id' => ['nullable', 'integer', 'exists:dc_user,id'],
        ]);

        $managerId = isset($validated['manager_user_id']) && $validated['manager_user_id'] !== ''
            ? (int) $validated['manager_user_id']
            : null;

        if ($managerId !== null) {
            $manager = User::query()->find($managerId);
            $keepingCurrent = $existing !== null && (int) $existing->manager_user_id === $managerId;
            if (! $manager || (! $keepingCurrent && ! $manager->canBeSchoolManager())) {
                throw ValidationException::withMessages([
                    'manager_user_id' => 'The manager must be a District Manager or District View user.',

                ]);
            }
        }

        return [
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'is_active' => $request->boolean('is_active'),
            'manager_user_id' => $managerId,
        ];
    }

    /**
     * @return Collection<int, User>
     */
    private function managerCandidates(?School $school = null): Collection
    {
        $managers = User::query()
            ->where('is_disabled', false)
            ->where(function ($query) {
                $query->where('is_district_manager', true)
                    ->orWhere('is_district_view', true);
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();

        if ($school?->manager_user_id && ! $managers->contains('id', $school->manager_user_id)) {
            $current = User::query()->find($school->manager_user_id);
            if ($current) {
                $managers->push($current);
            }
        }

        return $managers;
    }
}
