<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Services\Branding;
use App\Support\ShowInactive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SchoolController extends Controller
{
    public function index(Request $request, Branding $branding): View
    {
        $showInactive = ShowInactive::fromRequest($request);

        $schools = School::query()
            ->when(! $showInactive, fn ($query) => $query->active())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.schools.index', [
            'branding' => $branding,
            'schools' => $schools,
            'showInactive' => $showInactive,
        ]);
    }

    public function show(Request $request, Branding $branding, School $school): View
    {
        $showInactive = ShowInactive::fromRequest($request);

        $assignments = $school->roleAssignments()
            ->with(['user', 'role'])
            ->when(! $showInactive, fn ($query) => $query->where('is_active', true))
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        return view('admin.schools.show', [
            'branding' => $branding,
            'school' => $school,
            'assignments' => $assignments,
            'showInactive' => $showInactive,
        ]);
    }

    public function create(Branding $branding): View
    {
        return view('admin.schools.form', [
            'branding' => $branding,
            'school' => new School(['is_active' => true]),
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
            'mode' => 'edit',
        ]);
    }

    public function update(Request $request, School $school): RedirectResponse
    {
        $school->fill($this->validated($request))->save();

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
     * @return array{name: string, code: ?string, is_active: bool, sort_order: ?int}
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        return [
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'is_active' => $request->boolean('is_active'),
            'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : null,
        ];
    }
}
