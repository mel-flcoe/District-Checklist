@php
    $toggleId = $id ?? $name;
    $toggleChecked = (bool) ($checked ?? false);
    $toggleDisabled = (bool) ($disabled ?? false);
    $toggleOmitName = (bool) ($omitName ?? false);
    $toggleOnchange = $onchange ?? null;
@endphp
<div class="check-row dc-toggle-row">
    @unless ($toggleDisabled || $toggleOmitName)
        <input type="hidden" name="{{ $name }}" value="0">
    @endunless
    <label class="dc-toggle" for="{{ $toggleId }}">
        <input
            id="{{ $toggleId }}"
            @unless ($toggleOmitName) name="{{ $name }}" @endunless
            type="checkbox"
            role="switch"
            value="1"
            @checked($toggleChecked)
            @disabled($toggleDisabled)
            @if ($toggleOnchange) onchange="{{ $toggleOnchange }}" @endif
        >
        <span class="dc-toggle-track" aria-hidden="true"></span>
        <span class="dc-toggle-text">{{ $label }}</span>
    </label>
</div>
