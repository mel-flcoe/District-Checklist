@extends('layouts.app')

@section('title', $task['title'].' — '.$branding->organizationName())

@section('content')
    <p><a class="dc-link" href="{{ route('school.my-tasks') }}">← My tasks</a></p>

    <h1 style="margin-top:0.5rem;font-size:1.75rem;letter-spacing:-0.02em;">{{ $task['title'] }}</h1>

    <dl class="muted" style="line-height:1.6;">
        <dt style="font-weight:600;color:inherit;">School</dt>
        <dd style="margin:0 0 0.75rem;">{{ $task['school']['name'] ?? '—' }}</dd>
        <dt style="font-weight:600;color:inherit;">Role</dt>
        <dd style="margin:0 0 0.75rem;">{{ $task['target_role']['name'] ?? '—' }}</dd>
        <dt style="font-weight:600;color:inherit;">Due date</dt>
        <dd style="margin:0 0 0.75rem;">{{ $task['due_date'] }}</dd>
        <dt style="font-weight:600;color:inherit;">Status</dt>
        <dd style="margin:0 0 0.75rem;"><span class="badge {{ $task['display_status'] }}">{{ str_replace('_', ' ', $task['display_status']) }}</span></dd>
        @if (($task['completed_by'] ?? '') !== '' || ($task['status'] ?? '') === 'completed')
            <dt style="font-weight:600;color:inherit;">Completed by</dt>
            <dd style="margin:0 0 0.75rem;">{{ $task['completed_by'] ?? '' }}</dd>
        @endif
    </dl>

    @include('partials.task-description-weblinks', [
        'descriptionHtml' => $task['description_html'] ?? '',
        'weblinks' => $task['weblinks'] ?? [],
    ])

    @if ($task['can_complete'])
        <div style="margin-top:1.25rem;">
            @include('partials.task-confirm-form', [
                'action' => route('school.tasks.complete', $task['id']),
                'buttonLabel' => 'Mark complete',
                'confirmMessage' => 'Mark “'.$task['title'].'” complete?',
            ])
        </div>
    @endif

    @if ($task['can_reopen'])
        <div style="margin-top:1.25rem;">
            @include('partials.task-confirm-form', [
                'action' => route('school.tasks.reopen', $task['id']),
                'buttonLabel' => 'Mark not completed',
                'buttonClass' => 'dc-btn secondary',
                'confirmMessage' => 'Mark “'.$task['title'].'” as not completed?',
            ])
        </div>
    @endif
@endsection
