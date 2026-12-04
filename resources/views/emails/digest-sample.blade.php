@php
    /** @var \App\Services\Branding $branding */
@endphp
<x-mail::message>
# {{ $branding->organizationName() }}

<img src="{{ $branding->logoUrl() }}" alt="{{ $branding->logoAlt() }}" style="max-height:64px;margin:0 0 16px;">

Hello {{ $recipientName }},

This is a **sample** daily digest template. Production digests will list tasks due in 7 / 3 / 1 days and overdue items, with one email per user per day.

<x-mail::button :url="config('app.url')">
Open District Checklist
</x-mail::button>

Thanks,<br>
{{ $branding->organizationName() }}
</x-mail::message>
