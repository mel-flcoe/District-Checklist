@php
    $descriptionHtml = $descriptionHtml ?? '';
    $weblinks = $weblinks ?? [];
@endphp

@if ($descriptionHtml !== '')
    <div class="dc-task-description" style="margin:0.75rem 0;line-height:1.55;max-width:42rem;">
        {!! $descriptionHtml !!}
    </div>
@endif

@if (count($weblinks) > 0)
    <ul class="dc-task-weblinks" style="margin:0.5rem 0 0;padding-left:1.15rem;line-height:1.6;">
        @foreach ($weblinks as $link)
            <li>
                <a class="dc-link" href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['name'] }}</a>
            </li>
        @endforeach
    </ul>
@endif
