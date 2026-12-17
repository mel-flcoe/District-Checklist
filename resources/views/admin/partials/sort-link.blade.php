@php
    $nextDir = ($sort === $column && $direction === 'asc') ? 'desc' : 'asc';
    $query = array_merge(request()->query(), ['sort' => $column, 'dir' => $nextDir]);
@endphp
<a class="dc-sort" href="{{ route($indexRoute, $query) }}">
    {{ $label }}
    @if ($sort === $column)
        <span aria-hidden="true">{{ $direction === 'asc' ? '↑' : '↓' }}</span>
    @endif
</a>
