@extends('layouts.app')

@section('title', 'Tasks — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">Task definitions</h1>
        <div style="display:flex;gap:0.65rem;flex-wrap:wrap;">
            @if ($canEditAdmin)
                <a class="dc-btn secondary" href="{{ route('admin.import.index') }}">Import/Export</a>
                <a class="dc-btn" href="{{ route('admin.tasks.create') }}">Add district task</a>
            @endif
        </div>
    </div>
    <p class="muted">Uses the task engine to materialize instances (fixed calendar recurrence).</p>

    @include('admin.partials.inactive-toggle', [
        'showInactive' => $showInactive,
        'indexRoute' => 'admin.tasks.index',
        'itemLabel' => 'inactive tasks',
    ])

    <div class="dc-table-wrap" role="region" aria-label="Task definitions" tabindex="0">
        <table class="dc-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Origin</th>
                    <th>Due / recurrence</th>
                    <th>Target</th>
                    <th>Active</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($definitions as $definition)
                    <tr>
                        <td>
                            <strong>{{ $definition->title }}</strong>
                            <div class="muted" style="font-size:0.85rem;">
                                {{ ucfirst($definition->completion_mode) }} ·
                                {{ $definition->school_target_mode === 'all_schools' ? 'All schools' : $definition->schools->pluck('name')->join(', ') }}
                            </div>
                        </td>
                        <td>{{ $definition->origin }}</td>
                        <td>
                            {{ \App\Support\DateDisplay::format($definition->anchor_due_date) }}
                            <div class="muted" style="font-size:0.85rem;">{{ $definition->recurrence }}</div>
                        </td>
                        <td>{{ $definition->targetRole?->name }}</td>
                        <td>{{ $definition->is_active ? 'Yes' : 'No' }}</td>
                        <td style="white-space:nowrap;">
                            @if ($canEditAdmin)
                                <a class="dc-link" href="{{ route('admin.tasks.edit', $definition) }}">Edit</a>
                                @if ($definition->is_active)
                                    ·
                                    <form method="post" action="{{ route('admin.tasks.destroy', $definition) }}" style="display:inline;">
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
                        <td colspan="6" class="muted">No task definitions to show.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
