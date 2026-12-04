<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(Branding $branding): View
    {
        $roles = Role::query()->orderBy('name')->get();

        return view('admin.roles.index', [
            'branding' => $branding,
            'roles' => $roles,
        ]);
    }

    public function create(Branding $branding): View
    {
        return view('admin.roles.form', [
            'branding' => $branding,
            'role' => new Role([
                'scope' => 'school',
                'can_complete_own' => true,
                'can_view_school_status' => false,
                'can_create_school_tasks' => false,
                'is_active' => true,
            ]),
            'mode' => 'create',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Role::query()->create($this->validated($request));

        return redirect()
            ->route('admin.roles.index')
            ->with('status', 'Role created.');
    }

    public function edit(Branding $branding, Role $role): View
    {
        return view('admin.roles.form', [
            'branding' => $branding,
            'role' => $role,
            'mode' => 'edit',
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $role->fill($this->validated($request, $role))->save();

        return redirect()
            ->route('admin.roles.index')
            ->with('status', 'Role updated.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        $role->is_active = false;
        $role->save();

        return redirect()
            ->route('admin.roles.index')
            ->with('status', 'Role deactivated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Role $existing = null): array
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('dc_role', 'name')->ignore($existing?->id),
            ],
            'scope' => ['required', 'in:district,school'],
            'description' => ['nullable', 'string'],
            'can_complete_own' => ['sometimes', 'boolean'],
            'can_view_school_status' => ['sometimes', 'boolean'],
            'can_create_school_tasks' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return [
            'name' => $validated['name'],
            'scope' => $validated['scope'],
            'description' => $validated['description'] ?? null,
            'can_complete_own' => $request->boolean('can_complete_own'),
            'can_view_school_status' => $request->boolean('can_view_school_status'),
            'can_create_school_tasks' => $request->boolean('can_create_school_tasks'),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
