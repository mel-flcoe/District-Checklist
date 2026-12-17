<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Branding;
use App\Support\ShowInactive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request, Branding $branding): View
    {
        $showInactive = ShowInactive::fromRequest($request);

        $users = User::query()
            ->when(! $showInactive, fn ($query) => $query->active())
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view('admin.users.index', [
            'branding' => $branding,
            'users' => $users,
            'showInactive' => $showInactive,
        ]);
    }

    public function create(Branding $branding): View
    {
        return view('admin.users.form', [
            'branding' => $branding,
            'user' => new User([
                'is_disabled' => false,
                'is_district_admin' => false,
            ]),
            'mode' => 'create',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        User::query()->create($data);

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'User created.');
    }

    public function edit(Branding $branding, User $user): View
    {
        return view('admin.users.form', [
            'branding' => $branding,
            'user' => $user,
            'mode' => 'edit',
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $user->fill($this->validated($request, $user))->save();

        return redirect()
            ->route('admin.users.index')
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
     * @return array{first_name: string, last_name: string, email: string, display_name: string, title: ?string, is_disabled: bool, is_district_admin: bool}
     */
    private function validated(Request $request, ?User $existing = null): array
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:50'],
            'last_name' => ['required', 'string', 'max:50'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('dc_user', 'email')->ignore($existing?->id),
            ],
            'display_name' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:128'],
            'is_disabled' => ['sometimes', 'boolean'],
            'is_district_admin' => ['sometimes', 'boolean'],
        ]);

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
            'is_district_admin' => $request->boolean('is_district_admin'),
        ];
    }
}
