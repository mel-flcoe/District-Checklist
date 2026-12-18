@php
    $weblinks = $weblinks ?? [];
@endphp
@if (count($weblinks) > 0)
    <div class="muted" style="font-size:0.85rem;margin-top:0.25rem;">
        @foreach ($weblinks as $index => $link)
            @if ($index > 0)
                <span aria-hidden="true"> · </span>
            @endif
            <a class="dc-link" href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['name'] }}</a>
        @endforeach
    </div>
@endif
