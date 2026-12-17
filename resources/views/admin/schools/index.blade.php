@extends('layouts.app')

@section('title', 'Schools — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">Schools</h1>
        <div style="display:flex;gap:0.65rem;flex-wrap:wrap;">
            @if ($canEditAdmin)
                <a class="dc-btn secondary" href="{{ route('admin.import.index') }}">Import CSV</a>
                <a class="dc-btn" href="{{ route('admin.schools.create') }}">Add school</a>
            @endif
        </div>
    </div>

    @include('admin.partials.inactive-toggle', [
        'showInactive' => $showInactive,
        'indexRoute' => 'admin.schools.index',
        'itemLabel' => 'inactive schools',
    ])

    <table class="dc-table" style="margin-top:1.25rem;">
        <thead>
            <tr>
                <th>Name</th>
                <th>Code</th>
                <th>Sort</th>
                <th>Active</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($schools as $school)
                <tr>
                    <td>
                        <a class="dc-link" href="{{ route('admin.schools.show', $school) }}"><strong>{{ $school->name }}</strong></a>
                    </td>
                    <td>{{ $school->code ?: '—' }}</td>
                    <td>{{ $school->sort_order ?? '—' }}</td>
                    <td>{{ $school->is_active ? 'Yes' : 'No' }}</td>
                    <td style="white-space:nowrap;">
                        <a class="dc-link" href="{{ route('admin.schools.show', $school) }}">View</a>
                        @if ($canEditAdmin)
                            ·
                            <a class="dc-link" href="{{ route('admin.schools.edit', $school) }}">Edit</a>
                        @endif
                        ·
                        <a class="dc-link" href="{{ route('admin.schools.print', $school) }}">Print</a>
                        @if ($canEditAdmin && $school->is_active)
                            ·
                            <form method="post" action="{{ route('admin.schools.destroy', $school) }}" style="display:inline;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="dc-link" style="background:none;border:none;padding:0;color:var(--dc-danger);cursor:pointer;font:inherit;font-weight:600;">Deactivate</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">No schools to show.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
