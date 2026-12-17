<div class="dc-inactive-toggle">
    <div class="check-row">
        <input
            id="show_inactive"
            type="checkbox"
            value="1"
            @checked($showInactive)
            onchange="window.location.href = this.checked ? @js(route($indexRoute, ['show_inactive' => 1])) : @js(route($indexRoute, ['show_inactive' => 0]))"
        >
        <label for="show_inactive">Show {{ $itemLabel }}</label>
    </div>
    <noscript>
        <form method="get" action="{{ route($indexRoute) }}">
            <label for="show_inactive_fallback">Show {{ $itemLabel }}</label>
            <select id="show_inactive_fallback" name="show_inactive">
                <option value="1" @selected($showInactive)>Yes</option>
                <option value="0" @selected(! $showInactive)>No</option>
            </select>
            <button class="dc-btn secondary" type="submit">Apply</button>
        </form>
    </noscript>
</div>
