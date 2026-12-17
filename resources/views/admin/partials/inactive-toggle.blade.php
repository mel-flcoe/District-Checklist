@php
    $toggleParams = $toggleParams ?? [];
    $showUrl = route($indexRoute, array_merge($toggleParams, ['show_inactive' => 1]));
    $hideUrl = route($indexRoute, array_merge($toggleParams, ['show_inactive' => 0]));
@endphp
<div class="dc-inactive-toggle">
    @include('admin.partials.toggle', [
        'id' => 'show_inactive',
        'name' => 'show_inactive',
        'label' => 'Show '.$itemLabel,
        'checked' => $showInactive,
        'omitName' => true,
        'onchange' => 'window.location.href = this.checked ? '.json_encode($showUrl).' : '.json_encode($hideUrl),
    ])
    <noscript>
        <form method="get" action="{{ route($indexRoute, $toggleParams) }}">
            @foreach ($toggleParams as $param => $value)
                <input type="hidden" name="{{ $param }}" value="{{ $value }}">
            @endforeach
            <label for="show_inactive_fallback">Show {{ $itemLabel }}</label>
            <select id="show_inactive_fallback" name="show_inactive">
                <option value="1" @selected($showInactive)>Yes</option>
                <option value="0" @selected(! $showInactive)>No</option>
            </select>
            <button class="dc-btn secondary" type="submit">Apply</button>
        </form>
    </noscript>
</div>
