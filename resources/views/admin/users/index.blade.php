@extends('layouts.app')

@section('title', 'Users — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">Users</h1>
        <div style="display:flex;gap:0.65rem;flex-wrap:wrap;">
            @if ($canSendManualUserNotification ?? false)
                <a class="dc-btn secondary" href="{{ route('admin.notifications.create') }}">Send notification</a>
            @endif
            @if ($canEditAdmin)
                <a class="dc-btn secondary" href="{{ route('admin.import.index') }}">Import/Export</a>
                <a class="dc-btn" href="{{ route('admin.users.create') }}">Add user</a>
            @endif
        </div>
    </div>

    @include('admin.partials.inactive-toggle', [
        'showInactive' => $showInactive,
        'indexRoute' => 'admin.users.index',
        'itemLabel' => 'inactive users',
        'toggleParams' => array_filter([
            'sort' => $sort,
            'dir' => $direction,
        ]),
    ])

    <div class="dc-table-wrap" role="region" aria-label="Users" tabindex="0">
        <table class="dc-table">
            <thead>
                <tr>
                    <th>@include('admin.partials.sort-link', ['column' => 'first_name', 'label' => 'First name', 'indexRoute' => 'admin.users.index', 'sort' => $sort, 'direction' => $direction])</th>
                    <th>@include('admin.partials.sort-link', ['column' => 'last_name', 'label' => 'Last name', 'indexRoute' => 'admin.users.index', 'sort' => $sort, 'direction' => $direction])</th>
                    <th>@include('admin.partials.sort-link', ['column' => 'title', 'label' => 'Title', 'indexRoute' => 'admin.users.index', 'sort' => $sort, 'direction' => $direction])</th>
                    <th>@include('admin.partials.sort-link', ['column' => 'email', 'label' => 'Email', 'indexRoute' => 'admin.users.index', 'sort' => $sort, 'direction' => $direction])</th>
                    <th>@include('admin.partials.sort-link', ['column' => 'is_district_manager', 'label' => 'District Manager', 'indexRoute' => 'admin.users.index', 'sort' => $sort, 'direction' => $direction])</th>
                    @if ($canAssignDistrictAdmin)
                        <th>@include('admin.partials.sort-link', ['column' => 'is_district_admin', 'label' => 'District Admin', 'indexRoute' => 'admin.users.index', 'sort' => $sort, 'direction' => $direction])</th>
                    @endif
                    <th>@include('admin.partials.sort-link', ['column' => 'is_district_view', 'label' => 'District View', 'indexRoute' => 'admin.users.index', 'sort' => $sort, 'direction' => $direction])</th>
                    <th>@include('admin.partials.sort-link', ['column' => 'is_disabled', 'label' => 'Disabled', 'indexRoute' => 'admin.users.index', 'sort' => $sort, 'direction' => $direction])</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td>
                            <a class="dc-link" href="{{ route('admin.users.show', $user) }}"><strong>{{ $user->first_name }}</strong></a>
                        </td>
                        <td>
                            <a class="dc-link" href="{{ route('admin.users.show', $user) }}"><strong>{{ $user->last_name }}</strong></a>
                        </td>
                        <td>{{ $user->title ?: '—' }}</td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->is_district_manager ? 'Yes' : 'No' }}</td>
                        @if ($canAssignDistrictAdmin)
                            <td>{{ $user->is_district_admin ? 'Yes' : 'No' }}</td>
                        @endif
                        <td>{{ $user->is_district_view ? 'Yes' : 'No' }}</td>
                        <td>{{ $user->is_disabled ? 'Yes' : 'No' }}</td>
                        <td style="white-space:nowrap;">
                            <a class="dc-link" href="{{ route('admin.users.show', $user) }}">View</a>
                            @if ($canEditAdmin && ! $user->is_disabled)
                                ·
                                <form method="post" action="{{ route('admin.users.destroy', $user) }}" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="dc-link" style="background:none;border:none;padding:0;color:var(--dc-danger);cursor:pointer;font:inherit;font-weight:600;">Disable</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canAssignDistrictAdmin ? 9 : 8 }}" class="muted">No users to show.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
