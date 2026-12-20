@extends('layouts.app')

@section('title', 'School status — '.$branding->organizationName())

@section('content')
    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">School status</h1>
    <p class="muted" style="max-width:40rem;line-height:1.5;">
        Open and completed instances for your school(s). Past due shows in red; due within 7 days is flagged.
        School creators cannot edit or delete district-origin items.
    </p>

    @include('admin.partials.managed-school-toggle', [
        'indexRoute' => 'school.status',
        'managedOnly' => $managedOnly ?? false,
        'canFilterManagedSchools' => $canFilterManagedSchools ?? false,
        'toggleParams' => array_filter([
            'school_id' => $selectedSchoolId,
        ]),
    ])

    @if ($schools->count() > 1)
        <form method="get" action="{{ route('school.status') }}" style="margin:1rem 0 1.25rem;">
            <label for="school_id" style="font-weight:600;display:block;margin-bottom:0.35rem;">School</label>
            <select id="school_id" name="school_id" onchange="this.form.submit()">
                <option value="">All my schools</option>
                @foreach ($schools as $school)
                    <option value="{{ $school->id }}" @selected((int) $selectedSchoolId === (int) $school->id)>
                        {{ $school->name }}
                    </option>
                @endforeach
            </select>
        </form>
    @endif

    @if ($tasks->isEmpty())
        <p class="muted">No task instances for this view yet.</p>
    @else
        <div class="dc-table-wrap">
            <table class="dc-table dc-table--stack">
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>School</th>
                        <th>Due</th>
                        <th>Origin</th>
                        <th>Status</th>
                        <th>Completed by</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tasks as $task)
                        <tr class="row-{{ $task['display_status'] }}">
                            <td data-label="Task">
                                <a class="dc-link" href="{{ route('school.tasks.show', $task['id']) }}"><strong>{{ $task['title'] }}</strong></a>
                                <div class="muted" style="font-size:0.85rem;">
                                    {{ ucfirst($task['completion_mode']) }}
                                    @if ($task['progress'])
                                        · {{ $task['progress']['completed'] }}/{{ $task['progress']['required'] }}
                                    @endif
                                    @if (! $task['can_edit'] && $task['origin'] === 'district')
                                        · district (read-only)
                                    @endif
                                </div>
                                @include('partials.task-description-teaser', ['teaser' => $task['description_teaser'] ?? ''])
                                @include('partials.task-weblinks-inline', ['weblinks' => $task['weblinks'] ?? []])
                            </td>
                            <td data-label="School">{{ $task['school']['name'] ?? '—' }}</td>
                            <td data-label="Due">{{ $task['due_date'] }}</td>
                            <td data-label="Origin">{{ ucfirst($task['origin']) }}</td>
                            <td data-label="Status"><span class="badge {{ $task['display_status'] }}">{{ str_replace('_', ' ', $task['display_status']) }}</span></td>
                            <td data-label="Completed by">{{ $task['completed_by'] ?? '' }}</td>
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
