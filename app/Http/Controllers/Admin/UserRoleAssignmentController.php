<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Branding;
use App\Support\AdminReturnTo;
use App\Support\ManagedSchoolFilter;
use App\Support\ShowInactive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserRoleAssignmentController extends Controller
{
    public function index(Request $request, Branding $branding): View
    {
        $showInactive = ShowInactive::fromRequest($request);

        $assignments = UserRoleAssignment::query()
            ->with(['user', 'role', 'school'])
            ->when(! $showInactive, fn ($query) => $query->where('is_active', true))
            ->orderByDesc('id')
            ->get();

        return view('admin.assignments.index', [
            'branding' => $branding,
            'assignments' => $assignments,
            'showInactive' => $showInactive,
        ]);
    }

    public function create(Request $request, Branding $branding): View
    {
        $managedOnly = ManagedSchoolFilter::fromRequest($request, $request->user());

        return view('admin.assignments.form', [
            'branding' => $branding,
            'assignment' => new UserRoleAssignment(['is_active' => true]),
            'users' => User::query()->orderBy('last_name')->orderBy('first_name')->get(),
            'roles' => Role::query()->where('is_active', true)->orderBy('name')->get(),
            'schools' => School::query()
                ->active()
                ->orderedByName()
                ->get(),
            'mode' => 'create',
            'managedOnly' => $managedOnly,
            'canFilterManagedSchools' => $request->user()?->managesSchools() ?? false,
            'managedSchoolIds' => $request->user()?->managedSchools()->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        UserRoleAssignment::query()->create($data);

        return AdminReturnTo::redirect(
            $request,
            'admin.assignments.index',
            [],
            'Role assignment created.',
        );
    }

    public function edit(Request $request, Branding $branding, UserRoleAssignment $assignment): View
    {
        $managedOnly = ManagedSchoolFilter::fromRequest($request, $request->user());

        return view('admin.assignments.form', [
            'branding' => $branding,
            'assignment' => $assignment,
            'users' => User::query()->orderBy('last_name')->orderBy('first_name')->get(),
            'roles' => Role::query()->orderBy('name')->get(),
            'schools' => School::query()->orderedByName()->get(),
            'mode' => 'edit',
            'managedOnly' => $managedOnly,
            'canFilterManagedSchools' => $request->user()?->managesSchools() ?? false,
            'managedSchoolIds' => $request->user()?->managedSchools()->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [],
        ]);
    }

    public function update(Request $request, UserRoleAssignment $assignment): RedirectResponse
    {
        $assignment->fill($this->validated($request, $assignment))->save();

        return AdminReturnTo::redirect(
            $request,
            'admin.assignments.index',
            [],
            'Role assignment updated.',
        );
    }

    public function destroy(Request $request, UserRoleAssignment $assignment): RedirectResponse
    {
        $assignment->is_active = false;
        $assignment->save();

        return AdminReturnTo::redirect(
            $request,
            'admin.assignments.index',
            [],
            'Role assignment deactivated.',
        );
    }

    /**
     * @return array{user_id: int, role_id: int, school_id: ?int, is_active: bool}
     */
    private function validated(Request $request, ?UserRoleAssignment $existing = null): array
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:dc_user,id'],
            'role_id' => ['required', 'integer', 'exists:dc_role,id'],
            'school_id' => ['nullable', 'integer', 'exists:dc_school,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $role = Role::query()->findOrFail((int) $validated['role_id']);
        $schoolId = isset($validated['school_id']) && $validated['school_id'] !== ''
            ? (int) $validated['school_id']
            : null;

        if ($role->scope === 'school' && $schoolId === null) {
            throw ValidationException::withMessages([
                'school_id' => 'School is required for school-scoped roles.',
            ]);
        }

        if ($role->scope === 'district' && $schoolId !== null) {
            throw ValidationException::withMessages([
                'school_id' => 'School must be empty for district-scoped roles.',
            ]);
        }

        $duplicate = UserRoleAssignment::query()
            ->where('user_id', (int) $validated['user_id'])
            ->where('role_id', (int) $validated['role_id'])
            ->when(
                $schoolId === null,
                fn ($q) => $q->whereNull('school_id'),
                fn ($q) => $q->where('school_id', $schoolId),
            )
            ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'role_id' => 'This user already has that role for the same school scope.',
            ]);
        }

        return [
            'user_id' => (int) $validated['user_id'],
            'role_id' => (int) $validated['role_id'],
            'school_id' => $schoolId,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
