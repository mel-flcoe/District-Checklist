@php
    /** @var array{title: string, due_date_is_past_due?: bool, description_teaser?: string, weblinks?: list<array{name: string, url: string}>} $task */
@endphp
@if (! empty($task['due_date_is_past_due']))
    <img
        src="{{ asset('images/past-due-warning.png') }}"
        alt="Past due"
        width="16"
        height="16"
        class="dc-past-due-warning-icon"
    >
@endif
<strong>{{ $task['title'] }}</strong>
@include('partials.task-description-teaser', ['teaser' => $task['description_teaser'] ?? ''])
@include('partials.task-weblinks-inline', ['weblinks' => $task['weblinks'] ?? []])