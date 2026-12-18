@extends('layouts.app')

@section('title', 'Role assignments — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">Role assignments</h1>
        <div style="display:flex;gap:0.65rem;flex-wrap:wrap;">
            @if ($canEditAdmin)
                <a class="dc-btn secondary" href="{{ route('admin.import.index') }}">Import/Export</a>
                <a class="dc-btn" href="{{ route('admin.assignments.create') }}">Assign role</a>
            @endif
        </div>
    </div>

    @include('admin.partials.inactive-toggle', [
        'showInactive' => $showInactive,
        'indexRoute' => 'admin.assignments.index',
        'itemLabel' => 'inactive role assignments',
    ])

    <div class="dc-table-wrap" role="region" aria-label="Role assignments" tabindex="0">
        <table class="dc-table dc-table--stack">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>School</th>
                    <th>Active</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($assignments as $assignment)
                    <tr>
                        <td data-label="User">
                            <strong>{{ $assignment->user?->display_name }}</strong>
                            @if ($assignment->user?->title)
                                <div class="muted" style="font-size:0.85rem;">{{ $assignment->user->title }}</div>
                            @endif
                            <div class="muted" style="font-size:0.85rem;">{{ $assignment->user?->email }}</div>
                        </td>
                        <td data-label="Role">{{ $assignment->role?->name }} ({{ $assignment->role?->scope }})</td>
                        <td data-label="School">{{ $assignment->school?->name ?? '—' }}</td>
                        <td data-label="Active">{{ $assignment->is_active ? 'Yes' : 'No' }}</td>
                        <td data-label="Actions" style="white-space:nowrap;">
                            @if ($canEditAdmin)
                                <a class="dc-link" href="{{ route('admin.assignments.edit', $assignment) }}">Edit</a>
                                @if ($assignment->is_active)
                                    ·
                                    <form method="post" action="{{ route('admin.assignments.destroy', $assignment) }}" style="display:inline;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="dc-link" style="background:none;border:none;padding:0;color:var(--dc-danger);cursor:pointer;font:inherit;font-weight:600;">Deactivate</button>
                                    </form>
                                @endif
                            @else
                                <span class="muted">View only</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="muted">No role assignments to show.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
