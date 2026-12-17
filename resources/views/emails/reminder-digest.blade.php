@php
    /** @var \App\Services\Branding $branding */
    /** @var array<string, list<\App\Models\TaskInstance>> $grouped */
@endphp
<x-mail::message>
# {{ $branding->organizationName() }}

<img src="{{ $branding->logoUrl() }}" alt="{{ $branding->logoAlt() }}" style="max-height:64px;margin:0 0 16px;">

Hello {{ $recipientName }},

Here is your daily task reminder digest for **{{ $digestDate }}**. Incomplete tasks appear once per day.

@foreach ($grouped as $bucket => $tasks)
## {{ \App\Services\Notifications\ReminderBucket::label($bucket) }}

@foreach ($tasks as $task)
- **{{ $task->title_snapshot }}** — due {{ \App\Support\DateDisplay::format($task->due_date) }}@if($task->school) ({{ $task->school->name }})@endif

@endforeach
@endforeach

<x-mail::button :url="$appUrl">
Open District Checklist
</x-mail::button>

Thanks,<br>
{{ $branding->organizationName() }}
</x-mail::message>
