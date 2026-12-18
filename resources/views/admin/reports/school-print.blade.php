@extends('layouts.app')

@section('title', 'Print report — '.$school->name)

@section('content')
    @include('admin.partials.nav')

    <div class="no-print" style="margin-bottom:1rem;display:flex;gap:0.75rem;flex-wrap:wrap;">
        <button class="dc-btn" type="button" onclick="window.print()">Print</button>
        <a class="dc-btn secondary" href="{{ route('admin.dashboard') }}">Back to dashboard</a>
    </div>

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">
        Uncompleted tasks — {{ $school->name }}
    </h1>
    <p class="muted">
        Pending, due soon, and past due open tasks.
        Generated {{ $generatedAt->timezone('America/New_York')->format('M d, Y') }} at {{ $generatedAt->timezone('America/New_York')->format('g:i A') }} (America/New_York).
    </p>

    @if ($tasks->isEmpty())
        <p class="muted">No uncompleted pending or past due tasks for this school.</p>
    @else
        <div class="dc-table-wrap">
            <table class="dc-table dc-table--stack">
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>Due</th>
                        <th>Status</th>
                        <th>Mode</th>
                        <th>Origin</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tasks as $task)
                        <tr class="row-{{ $task['display_status'] }}">
                            <td data-label="Task">@include('admin.partials.open-task-title', ['task' => $task])</td>
                            <td data-label="Due">@include('admin.partials.open-task-due', ['task' => $task])</td>
                            <td data-label="Status"><span class="badge {{ $task['display_status'] }}">{{ str_replace('_', ' ', $task['display_status']) }}</span></td>
                            <td data-label="Mode">{{ ucfirst($task['completion_mode']) }}</td>
                            <td data-label="Origin">{{ ucfirst($task['origin']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
