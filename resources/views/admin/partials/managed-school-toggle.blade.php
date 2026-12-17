@php
    $toggleParams = $toggleParams ?? [];
    $managedOnly = (bool) ($managedOnly ?? false);
    $clientFilter = (bool) ($clientFilter ?? false);
    $showManagedUrl = route($indexRoute, array_merge($toggleParams, ['managed_only' => 1]));
    $showAllUrl = route($indexRoute, array_merge($toggleParams, ['managed_only' => 0]));
    $onchange = $clientFilter
        ? 'window.dcFilterManagedSchools && window.dcFilterManagedSchools(this.checked)'
        : 'window.location.href = this.checked ? '.json_encode($showManagedUrl).' : '.json_encode($showAllUrl);
@endphp
@if ($canFilterManagedSchools ?? false)
    <div class="dc-inactive-toggle">
        @include('admin.partials.toggle', [
            'id' => 'managed_only',
            'name' => 'managed_only',
            'label' => 'Only schools I manage',
            'checked' => $managedOnly,
            'omitName' => true,
            'onchange' => $onchange,
        ])
        @unless ($clientFilter)
            <noscript>
                <form method="get" action="{{ route($indexRoute, $toggleParams) }}">
                    @foreach ($toggleParams as $param => $value)
                        <input type="hidden" name="{{ $param }}" value="{{ $value }}">
                    @endforeach
                    <label for="managed_only_fallback">Only schools I manage</label>
                    <select id="managed_only_fallback" name="managed_only">
                        <option value="0" @selected(! $managedOnly)>All schools</option>
                        <option value="1" @selected($managedOnly)>Only schools I manage</option>
                    </select>
                    <button class="dc-btn secondary" type="submit">Apply</button>
                </form>
            </noscript>
        @endunless
    </div>
    @if ($clientFilter)
        <script>
            window.dcFilterManagedSchools = function (managedOnly) {
                document.querySelectorAll('[data-school-managed]').forEach(function (el) {
                    var managed = el.getAttribute('data-school-managed') === '1';
                    var hide = managedOnly && !managed;
                    el.hidden = hide;
                    if (el.tagName === 'OPTION') {
                        el.disabled = hide;
                    }
                    if (hide) {
                        var checkbox = el.querySelector('input[type="checkbox"]');
                        if (checkbox) {
                            checkbox.checked = false;
                        }
                    }
                });
                document.querySelectorAll('select').forEach(function (select) {
                    var selected = select.options[select.selectedIndex];
                    if (!selected || !selected.hidden) {
                        return;
                    }
                    var fallback = Array.prototype.find.call(select.options, function (option) {
                        return !option.hidden && !option.disabled;
                    });
                    if (fallback) {
                        select.value = fallback.value;
                    }
                });
            };
            document.addEventListener('DOMContentLoaded', function () {
                var toggle = document.getElementById('managed_only');
                if (toggle) {
                    window.dcFilterManagedSchools(toggle.checked);
                }
            });
        </script>
    @endif
@endif
