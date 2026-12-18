@extends('layouts.app')

@section('title', $school->name.' — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">{{ $school->name }}</h1>
        <div style="display:flex;gap:0.65rem;flex-wrap:wrap;">
            <a class="dc-btn secondary" href="{{ route('admin.schools.index') }}">Back to schools</a>
            @if ($canEditAdmin)
                <a class="dc-btn secondary" href="{{ route('admin.schools.edit', $school) }}">Edit school</a>
            @endif
            <a class="dc-btn secondary" href="{{ route('admin.schools.print', $school) }}">Print</a>
        </div>
    </div>

    <dl class="dc-detail">
        <div><dt>Code</dt><dd>{{ $school->code ?: '—' }}</dd></div>
        <div><dt>Manager</dt><dd>{{ $school->manager?->display_name ?: '—' }}</dd></div>
        <div><dt>Active</dt><dd>{{ $school->is_active ? 'Yes' : 'No' }}</dd></div>
    </dl>

    <h2 style="font-size:1.15rem;margin:1.5rem 0 0.5rem;">Open tasks</h2>
    <p class="muted">Past due and upcoming open tasks for this school, sorted by due date.</p>

    @if ($tasks->isEmpty())
        <p class="muted">No open pending or past due tasks for this school.</p>
    @else
        <div class="dc-table-wrap">
            <table class="dc-table dc-table--stack">
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>Due</th>
                        <th>Status</th>
                        <th>Origin</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tasks as $task)
                        <tr class="row-{{ $task['display_status'] }}">
                            <td data-label="Task">@include('admin.partials.open-task-title', ['task' => $task])</td>
                            <td data-label="Due">@include('admin.partials.open-task-due', ['task' => $task])</td>
                            <td data-label="Status"><span class="badge {{ $task['display_status'] }}">{{ str_replace('_', ' ', $task['display_status']) }}</span></td>
                            <td data-label="Origin">{{ ucfirst($task['origin']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 style="font-size:1.15rem;margin:1.5rem 0 0.5rem;">Users and roles</h2>
    <p class="muted">People associated with this school and the roles they hold here.</p>

    @include('admin.partials.inactive-toggle', [
        'showInactive' => $showInactive,
        'indexRoute' => 'admin.schools.show',
        'itemLabel' => 'inactive roles',
        'toggleParams' => ['school' => $school],
    ])

    <div class="dc-table-wrap" role="region" aria-label="Users and roles" tabindex="0">
        <table class="dc-table">
            <thead>
                <tr>
                    <th>First name</th>
                    <th>Last name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Active</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($assignments as $assignment)
                    <tr>
                        <td>
                            @if ($assignment->user)
                                <a class="dc-link" href="{{ route('admin.users.show', $assignment->user) }}">{{ $assignment->user->first_name }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $assignment->user?->last_name ?? '—' }}</td>
                        <td>{{ $assignment->user?->email ?? '—' }}</td>
                        <td>{{ $assignment->role?->name }} ({{ $assignment->role?->scope }})</td>
                        <td>{{ $assignment->is_active ? 'Yes' : 'No' }}</td>
                        <td style="white-space:nowrap;">
                            @if ($canEditAdmin)
                                <a class="dc-link" href="{{ route('admin.assignments.edit', ['assignment' => $assignment, 'return_to' => route('admin.schools.show', $school, false)]) }}">Edit</a>
                                @if ($assignment->is_active)
                                    ·
                                    <form method="post" action="{{ route('admin.assignments.destroy', $assignment) }}" style="display:inline;">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="return_to" value="{{ route('admin.schools.show', $school, false) }}">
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
                        <td colspan="6" class="muted">No users associated with this school.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
