@php
    /** @var array{due_date: string, due_date_is_past_due?: bool} $task */
@endphp
<span @class(['dc-past-due-due-date' => ! empty($task['due_date_is_past_due'])])>{{ $task['due_date'] }}</span>