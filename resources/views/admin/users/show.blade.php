@extends('layouts.app')

@section('title', $user->first_name.' '.$user->last_name.' — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">{{ $user->first_name }} {{ $user->last_name }}</h1>
        <div style="display:flex;gap:0.65rem;flex-wrap:wrap;">
            @if (($canSendManualUserNotification ?? false) && ! $user->is_disabled)
                <a class="dc-btn" href="{{ route('admin.users.notification.confirm', $user) }}">Send notification</a>
            @endif
            @if ($canViewActivityLogs ?? false)
                <a class="dc-btn secondary" href="{{ route('admin.email-log.index', ['user_id' => $user->id]) }}">Email log</a>
            @endif
            <a class="dc-btn secondary" href="{{ route('admin.users.index') }}">Back to users</a>
        </div>
    </div>
    <p class="muted">Matched to Microsoft sign-in by email only — no Entra object ID is stored.</p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <dl class="dc-detail">
        <div><dt>First name</dt><dd>{{ $user->first_name }}</dd></div>
        <div><dt>Last name</dt><dd>{{ $user->last_name }}</dd></div>
        <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
        <div><dt>Display name</dt><dd>{{ $user->display_name }}</dd></div>
        <div><dt>Title</dt><dd>{{ $user->title ?: '—' }}</dd></div>
    </dl>

    <form class="dc-form" method="post" action="{{ route('admin.users.update', $user) }}">
        @csrf
        @method('PUT')

        @include('admin.partials.toggle', [
            'id' => 'is_district_manager',
            'name' => 'is_district_manager',
            'label' => 'District Manager (app-managed)',
            'checked' => old('is_district_manager', $user->is_district_manager),
            'disabled' => ! $canEditAdmin,
        ])

        @if ($canAssignDistrictAdmin)
            @include('admin.partials.toggle', [
                'id' => 'is_district_admin',
                'name' => 'is_district_admin',
                'label' => 'District Admin (elevated, app-managed)',
                'checked' => old('is_district_admin', $user->is_district_admin),
                'disabled' => ! $canEditAdmin,
            ])
        @endif

        @include('admin.partials.toggle', [
            'id' => 'is_district_view',
            'name' => 'is_district_view',
            'label' => 'District View (app-managed, read-only)',
            'checked' => old('is_district_view', $user->is_district_view),
            'disabled' => ! $canEditAdmin,
        ])

        @include('admin.partials.toggle', [
            'id' => 'is_disabled',
            'name' => 'is_disabled',
            'label' => 'Disabled',
            'checked' => old('is_disabled', $user->is_disabled),
            'disabled' => ! $canEditAdmin,
        ])

        @if ($canEditAdmin)
            <div class="actions">
                <button class="dc-btn" type="submit">Save</button>
            </div>
        @endif
    </form>

    <h2 style="font-size:1.15rem;margin:2rem 0 0.5rem;">Role assignments</h2>
    @include('admin.partials.inactive-toggle', [
        'showInactive' => $showInactive,
        'indexRoute' => 'admin.users.show',
        'itemLabel' => 'inactive roles',
        'toggleParams' => ['user' => $user],
    ])

    <div class="dc-table-wrap" role="region" aria-label="Role assignments" tabindex="0">
        <table class="dc-table dc-table--stack">
            <thead>
                <tr>
                    <th>Role</th>
                    <th>Scope</th>
                    <th>School</th>
                    <th>Active</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($assignments as $assignment)
                    <tr>
                        <td data-label="Role">{{ $assignment->role?->name }}</td>
                        <td data-label="Scope">{{ $assignment->role?->scope }}</td>
                        <td data-label="School">{{ $assignment->school?->name ?? '—' }}</td>
                        <td data-label="Active">{{ $assignment->is_active ? 'Yes' : 'No' }}</td>
                        <td data-label="Actions" style="white-space:nowrap;">
                            @if ($canEditAdmin)
                                <a class="dc-link" href="{{ route('admin.assignments.edit', ['assignment' => $assignment, 'return_to' => route('admin.users.show', $user, false)]) }}">Edit</a>
                                @if ($assignment->is_active)
                                    ·
                                    <form method="post" action="{{ route('admin.assignments.destroy', $assignment) }}" style="display:inline;">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="return_to" value="{{ route('admin.users.show', $user, false) }}">
                                        <button type="submit" class="dc-link" style="background:none;border:none;padding:0;color:var(--dc-danger);cursor:pointer;font:inherit;font-weight:600;">Disable</button>
                                    </form>
                                @endif
                            @else
                                <span class="muted">View only</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="muted">No roles to show.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 style="font-size:1.15rem;margin:2rem 0 0.5rem;">Completed tasks</h2>
    <div class="dc-table-wrap" role="region" aria-label="Completed tasks" tabindex="0">
        <table class="dc-table dc-table--stack">
            <thead>
                <tr>
                    <th>Task</th>
                    <th>School</th>
                    <th>Completed on</th>
                    <th>Completed by</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($completions ?? [] as $completion)
                    <tr>
                        <td data-label="Task">{{ $completion->instance?->title_snapshot ?? '—' }}</td>
                        <td data-label="School">{{ $completion->instance?->school?->name ?? '—' }}</td>
                        <td data-label="Completed on">{{ \App\Support\DateDisplay::format($completion->completed_on) }}</td>
                        <td data-label="Completed by">{{ $completion->completedByDisplayName() }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="muted">No completed tasks to show.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('admin.users.partials.exclusive-flags')
@endsection
