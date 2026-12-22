@extends('layouts.app')

@section('title', 'Admin dashboard — '.$branding->applicationName())

@section('content')
    @include('admin.partials.nav')

    @include('partials.district-program-overview', ['accessSummary' => $accessSummary])

    <h2 style="margin-top:0;font-size:1.35rem;letter-spacing:-0.02em;">District Manager dashboard</h2>
    <p class="muted" style="max-width:42rem;line-height:1.5;">
        Each school {{ $dashboardLayout === 'rows' ? 'row' : 'tile' }} shows open tasks due within 7 days and past due.
        Items turn <strong>red</strong> when any task is past due; otherwise <strong>green</strong>.
    </p>

    <div class="dc-layout-toggle">
        <span class="muted" style="font-size:0.9rem;font-weight:600;">Layout</span>
        <a class="dc-btn {{ $dashboardLayout === 'tiles' ? '' : 'secondary' }}" href="{{ route('admin.dashboard', array_filter(['layout' => 'tiles', 'managed_only' => $managedOnly ? 1 : null])) }}">Tiles</a>
        <a class="dc-btn {{ $dashboardLayout === 'rows' ? '' : 'secondary' }}" href="{{ route('admin.dashboard', array_filter(['layout' => 'rows', 'managed_only' => $managedOnly ? 1 : null])) }}">Rows</a>
    </div>

    @include('admin.partials.managed-school-toggle', [
        'indexRoute' => 'admin.dashboard',
        'managedOnly' => $managedOnly,
        'canFilterManagedSchools' => $canFilterManagedSchools,
    ])

    <div class="tile-grid {{ $dashboardLayout === 'rows' ? 'layout-rows' : '' }}" data-layout="{{ $dashboardLayout }}">
        @forelse ($tiles as $tile)
            <a
                class="school-tile {{ $tile['tile_color'] }}"
                href="{{ route('admin.schools.print', $tile['school']) }}"
                data-tile-color="{{ $tile['tile_color'] }}"
                data-school-id="{{ $tile['school']->id }}"
            >
                <h3>{{ $tile['school']->name }}</h3>
                <div class="counts">
                    <div>Due ≤7 days: {{ $tile['due_soon_count'] }}</div>
                    <div>Past due: {{ $tile['past_due_count'] }}</div>
                </div>
            </a>
        @empty
            <p class="muted">No active schools yet.@if ($canEditAdmin) <a href="{{ route('admin.schools.create') }}">Add a school</a>.@endif</p>
        @endforelse
    </div>

    <h2 style="font-size:1.25rem;margin:0 0 0.35rem;">Schools × tasks</h2>
    <p class="muted" style="margin-top:0;">Status grid for open and completed instances across active schools.</p>

    @php($grid = $grid)
    @if (empty($grid['task_titles']) || $grid['schools']->isEmpty())
        <p class="muted">No task instances to show yet.</p>
    @else
        <div class="status-grid-wrap" role="region" aria-label="Schools by tasks status grid" tabindex="0">
            <table class="dc-table status-grid">
                <thead>
                    <tr>
                        <th>Task</th>
                        @foreach ($grid['schools'] as $school)
                            <th class="school-col">{{ $school->code ?: $school->name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($grid['task_titles'] as $title)
                        <tr>
                            <td><strong>{{ $title }}</strong></td>
                            @foreach ($grid['schools'] as $school)
                                @php($cell = $grid['cells'][$title][(int) $school->id] ?? null)
                                <td>
                                    @if ($cell)
                                        <span class="badge {{ $cell['status'] }}" title="Due {{ $cell['due_date'] }}">
                                            {{ str_replace('_', ' ', $cell['status']) }}
                                        </span>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
