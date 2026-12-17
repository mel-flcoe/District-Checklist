@extends('layouts.app')

@section('title', 'Users — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">Users</h1>
        <div style="display:flex;gap:0.65rem;flex-wrap:wrap;">
            <a class="dc-btn secondary" href="{{ route('admin.import.index') }}">Import CSV</a>
            <a class="dc-btn" href="{{ route('admin.users.create') }}">Add user</a>
        </div>
    </div>

    @include('admin.partials.inactive-toggle', [
        'showInactive' => $showInactive,
        'indexRoute' => 'admin.users.index',
        'itemLabel' => 'inactive users',
    ])

    <table class="dc-table" style="margin-top:1.25rem;">
        <thead>
            <tr>
                <th>Name</th>
                <th>Title</th>
                <th>Email</th>
                <th>District Admin</th>
                <th>Disabled</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($users as $user)
                <tr>
                    <td><strong>{{ $user->display_name }}</strong></td>
                    <td>{{ $user->title ?: '—' }}</td>
                    <td>{{ $user->email }}</td>
                    <td>{{ $user->is_district_admin ? 'Yes' : 'No' }}</td>
                    <td>{{ $user->is_disabled ? 'Yes' : 'No' }}</td>
                    <td style="white-space:nowrap;">
                        <a class="dc-link" href="{{ route('admin.users.edit', $user) }}">Edit</a>
                        @unless ($user->is_disabled)
                            ·
                            <form method="post" action="{{ route('admin.users.destroy', $user) }}" style="display:inline;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="dc-link" style="background:none;border:none;padding:0;color:var(--dc-danger);cursor:pointer;font:inherit;font-weight:600;">Disable</button>
                            </form>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="muted">No users to show.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
