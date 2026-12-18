@php
    $teaser = $teaser ?? '';
@endphp
@if ($teaser !== '')
    <div class="muted" style="font-size:0.85rem;margin-top:0.25rem;max-width:42rem;line-height:1.4;">{{ $teaser }}</div>
@endif
