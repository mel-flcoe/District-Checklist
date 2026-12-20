<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TaskCompletion;
use App\Models\User;
use App\Services\Branding;
use App\Support\ShowInactive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    /** @var list<string> */
    private const SORTABLE_COLUMNS = [
        'first_name',
        'last_name',
        'title',
        'email',
        'is_district_manager',
        'is_district_admin',
        'is_district_view',
        'is_disabled',
    ];

    public function index(Request $request, Branding $branding): View
    {
        $showInactive = ShowInactive::fromRequest($request);
        [$sort, $direction] = $this->sortState($request);

        $users = User::query()
            ->when(! $showInactive, fn ($query) => $query->active())
            ->orderBy($sort, $direction)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();

        return view('admin.users.index', [
            'branding' => $branding,
            'users' => $users,
            'showInactive' => $showInactive,
            'sort' => $sort,
            'direction' => $direction,
            'canAssignDistrictAdmin' => $request->user()?->canAssignDistrictAdmin() ?? false,
        ]);
    }

    public function create(Request $request, Branding $branding): View
    {
        return view('admin.users.form', [
            'branding' => $branding,
            'user' => new User([
                'is_disabled' => false,
                'is_district_manager' => false,
                'is_district_admin' => false,
                'is_district_view' => false,
            ]),
            'mode' => 'create',
            'canAssignDistrictAdmin' => $request->user()?->canAssignDistrictAdmin() ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = User::query()->create($this->validatedIdentity($request));

        return redirect()
            ->route('admin.users.show', $user)
            ->with('status', 'User created.');
    }

    public function show(Request $request, Branding $branding, User $user): View
    {
        $showInactive = ShowInactive::fromRequest($request);

        $assignments = $user->roleAssignments()
            ->with(['role', 'school'])
            ->when(! $showInactive, fn ($query) => $query->where('is_active', true))
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        $completions = TaskCompletion::query()
            ->with(['instance.school', 'completedBy'])
            ->where(function ($query) use ($user): void {
                $query->where('completed_by_id', $user->id)
                    ->orWhere('assignee_id', $user->id);
            })
            ->orderByDesc('completed_on')
            ->orderByDesc('id')
            ->get();

        return view('admin.users.show', [
            'branding' => $branding,
            'user' => $user,
            'assignments' => $assignments,
            'completions' => $completions,
            'showInactive' => $showInactive,
            'canAssignDistrictAdmin' => $request->user()?->canAssignDistrictAdmin() ?? false,
        ]);
    }

    public function edit(User $user): RedirectResponse
    {
        return redirect()->route('admin.users.show', $user);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $user->fill($this->validatedFlags($request, $user))->save();

        return redirect()
            ->route('admin.users.show', $user)
            ->with('status', 'User updated.');
    }

    /**
     * Disable (soft) — keeps SoR row; blocks login/digests/completions.
     */
    public function destroy(User $user): RedirectResponse
    {
        $user->is_disabled = true;
        $user->save();

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'User disabled.');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function sortState(Request $request): array
    {
        $sort = (string) $request->query('sort', 'last_name');
        if (! in_array($sort, self::SORTABLE_COLUMNS, true)) {
            return ['last_name', 'asc'];
        }

        $direction = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        return [$sort, $direction];
    }

    /**
     * @return array{first_name: string, last_name: string, email: string, display_name: string, title: ?string, is_disabled: bool, is_district_manager: bool, is_district_admin: bool, is_district_view: bool}
     */
    private function validatedIdentity(Request $request): array
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:50'],
            'last_name' => ['required', 'string', 'max:50'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('dc_user', 'email'),
            ],
            'display_name' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:128'],
            'is_disabled' => ['sometimes', 'boolean'],
            'is_district_manager' => ['sometimes', 'boolean'],
            'is_district_admin' => ['sometimes', 'boolean'],
            'is_district_view' => ['sometimes', 'boolean'],
        ]);

        $flags = $this->exclusiveDistrictFlags($request, null);
        $first = $validated['first_name'];
        $last = $validated['last_name'];
        $display = trim((string) ($validated['display_name'] ?? ''));
        if ($display === '') {
            $display = "{$first} {$last}";
        }

        $title = trim((string) ($validated['title'] ?? ''));

        return [
            'first_name' => $first,
            'last_name' => $last,
            'email' => strtolower(trim($validated['email'])),
            'display_name' => $display,
            'title' => $title !== '' ? $title : null,
            'is_disabled' => $request->boolean('is_disabled'),
            'is_district_manager' => $flags['is_district_manager'],
            'is_district_admin' => $flags['is_district_admin'],
            'is_district_view' => $flags['is_district_view'],
        ];
    }

    /**
     * @return array{is_disabled: bool, is_district_manager: bool, is_district_admin: bool, is_district_view: bool}
     */
    private function validatedFlags(Request $request, User $existing): array
    {
        $request->validate([
            'is_disabled' => ['sometimes', 'boolean'],
            'is_district_manager' => ['sometimes', 'boolean'],
            'is_district_admin' => ['sometimes', 'boolean'],
            'is_district_view' => ['sometimes', 'boolean'],
        ]);

        $flags = $this->exclusiveDistrictFlags($request, $existing);

        return [
            'is_disabled' => $request->boolean('is_disabled'),
            'is_district_manager' => $flags['is_district_manager'],
            'is_district_admin' => $flags['is_district_admin'],
            'is_district_view' => $flags['is_district_view'],
        ];
    }

    /**
     * @return array{is_district_manager: bool, is_district_admin: bool, is_district_view: bool}
     */
    private function exclusiveDistrictFlags(Request $request, ?User $existing): array
    {
        $isDistrictManager = $request->boolean('is_district_manager');
        $isDistrictView = $request->boolean('is_district_view');
        $actor = $request->user();
        $canAssign = $actor?->canAssignDistrictAdmin() ?? false;

        if ($canAssign) {
            $isDistrictAdmin = $request->boolean('is_district_admin');
        } else {
            $isDistrictAdmin = $existing?->is_district_admin ?? false;
        }

        if (($isDistrictManager || $isDistrictAdmin) && $isDistrictView) {
            throw ValidationException::withMessages([
                'is_district_view' => 'A user cannot have District View together with District Manager or District Admin.',
            ]);
        }

        return [
            'is_district_manager' => $isDistrictManager,
            'is_district_admin' => $isDistrictAdmin,
            'is_district_view' => $isDistrictView,
        ];
    }
}
