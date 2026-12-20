@extends('layouts.app')

@section('title', 'My tasks — '.$branding->organizationName())

@section('content')
    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">My tasks</h1>
    <p class="muted" style="max-width:40rem;line-height:1.5;">
        Open checklist items assigned to your role, plus completed work you can reopen.
        School-mode tasks clear for the whole school; individual-mode tasks clear only for you.
    </p>

    <h2 style="margin:1.5rem 0 0.5rem;font-size:1.2rem;">Open</h2>
    @if ($tasks->isEmpty())
        <p class="muted">No open tasks need your action right now.</p>
    @else
        <div class="dc-table-wrap">
            <table class="dc-table dc-table--stack">
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>School</th>
                        <th>Due</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tasks as $task)
                        <tr class="row-{{ $task['display_status'] }}">
                            <td data-label="Task">
                                <a class="dc-link" href="{{ route('school.tasks.show', $task['id']) }}"><strong>{{ $task['title'] }}</strong></a>
                                <div class="muted" style="font-size:0.85rem;margin-top:0.2rem;">
                                    {{ ucfirst($task['completion_mode']) }} · {{ ucfirst($task['origin']) }}
                                    @if ($task['progress'])
                                        · {{ $task['progress']['completed'] }}/{{ $task['progress']['required'] }} done
                                    @endif
                                </div>
                                @include('partials.task-description-teaser', ['teaser' => $task['description_teaser'] ?? ''])
                                @include('partials.task-weblinks-inline', ['weblinks' => $task['weblinks'] ?? []])
                            </td>
                            <td data-label="School">{{ $task['school']['name'] ?? '—' }}</td>
                            <td data-label="Due">{{ $task['due_date'] }}</td>
                            <td data-label="Status"><span class="badge {{ $task['display_status'] }}">{{ str_replace('_', ' ', $task['display_status']) }}</span></td>
                            <td data-label="">
                                @if ($task['can_complete'])
                                    @include('partials.task-confirm-form', [
                                        'action' => route('school.tasks.complete', $task['id']),
                                        'buttonLabel' => 'Complete',
                                        'confirmMessage' => 'Mark “'.$task['title'].'” complete?',
                                    ])
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 style="margin:2rem 0 0.5rem;font-size:1.2rem;">Completed</h2>
    @if (($completedTasks ?? collect())->isEmpty())
        <p class="muted">No completed tasks in your history yet.</p>
    @else
        <div class="dc-table-wrap">
            <table class="dc-table dc-table--stack">
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>School</th>
                        <th>Due</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($completedTasks as $task)
                        <tr class="row-{{ $task['display_status'] }}">
                            <td data-label="Task">
                                <a class="dc-link" href="{{ route('school.tasks.show', $task['id']) }}"><strong>{{ $task['title'] }}</strong></a>
                                <div class="muted" style="font-size:0.85rem;margin-top:0.2rem;">
                                    {{ ucfirst($task['completion_mode']) }} · {{ ucfirst($task['origin']) }}
                                    @if ($task['progress'])
                                        · {{ $task['progress']['completed'] }}/{{ $task['progress']['required'] }} done
                                    @endif
                                </div>
                                @include('partials.task-description-teaser', ['teaser' => $task['description_teaser'] ?? ''])
                                @include('partials.task-weblinks-inline', ['weblinks' => $task['weblinks'] ?? []])
                                @include('partials.task-completed-by', ['completedBy' => $task['completed_by'] ?? ''])
                            </td>
                            <td data-label="School">{{ $task['school']['name'] ?? '—' }}</td>
                            <td data-label="Due">{{ $task['due_date'] }}</td>
                            <td data-label="Status"><span class="badge {{ $task['display_status'] }}">{{ str_replace('_', ' ', $task['display_status']) }}</span></td>
                            <td data-label="">
                                @if ($task['can_reopen'])
                                    @include('partials.task-confirm-form', [
                                        'action' => route('school.tasks.reopen', $task['id']),
                                        'buttonLabel' => 'Mark not completed',
                                        'buttonClass' => 'dc-btn secondary',
                                        'confirmMessage' => 'Mark “'.$task['title'].'” as not completed?',
                                    ])
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
