@extends('layouts.app')

@section('title', 'Roles — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">Roles</h1>
        @if ($canEditAdmin)
            <a class="dc-btn" href="{{ route('admin.roles.create') }}">Add role</a>
        @endif
    </div>

    <div class="dc-table-wrap" role="region" aria-label="Roles" tabindex="0">
        <table class="dc-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Scope</th>
                    <th>Complete</th>
                    <th>View school</th>
                    <th>Create tasks</th>
                    <th>Active</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr>
                        <td><strong>{{ $role->name }}</strong></td>
                        <td>{{ $role->scope }}</td>
                        <td>{{ $role->can_complete_own ? 'Yes' : 'No' }}</td>
                        <td>{{ $role->can_view_school_status ? 'Yes' : 'No' }}</td>
                        <td>{{ $role->can_create_school_tasks ? 'Yes' : 'No' }}</td>
                        <td>{{ $role->is_active ? 'Yes' : 'No' }}</td>
                        <td style="white-space:nowrap;">
                            @if ($canEditAdmin)
                                <a class="dc-link" href="{{ route('admin.roles.edit', $role) }}">Edit</a>
                                @if ($role->is_active)
                                    ·
                                    <form method="post" action="{{ route('admin.roles.destroy', $role) }}" style="display:inline;">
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
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
