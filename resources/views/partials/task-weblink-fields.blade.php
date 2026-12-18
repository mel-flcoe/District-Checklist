@php
    /** @var \App\Models\TaskDefinition|null $definition */
    $definition = $definition ?? null;
    $editable = $editable ?? true;
@endphp

<div style="margin-top:0.75rem;padding-top:0.75rem;border-top:1px solid var(--dc-border);">
    <p style="font-weight:600;margin:0 0 0.35rem;">Weblinks (optional)</p>
    <p class="muted" style="margin:0 0 0.75rem;font-size:0.9rem;">
        Up to two https:// links. If a URL is set without a name, the link text defaults to “Open resource”.
    </p>

    @foreach ([1, 2] as $slot)
        <div style="display:grid;grid-template-columns:1fr 1.4fr;gap:0.75rem;margin-bottom:0.75rem;">
            <div>
                <label for="weblink{{ $slot }}_name">Weblink {{ $slot }} name</label>
                <input
                    id="weblink{{ $slot }}_name"
                    name="weblink{{ $slot }}_name"
                    type="text"
                    maxlength="200"
                    value="{{ old('weblink'.$slot.'_name', $definition?->{'weblink'.$slot.'_name'}) }}"
                    @disabled(! $editable)
                >
            </div>
            <div>
                <label for="weblink{{ $slot }}_url">Weblink {{ $slot }} URL</label>
                <input
                    id="weblink{{ $slot }}_url"
                    name="weblink{{ $slot }}_url"
                    type="url"
                    maxlength="2000"
                    placeholder="https://"
                    value="{{ old('weblink'.$slot.'_url', $definition?->{'weblink'.$slot.'_url'}) }}"
                    @disabled(! $editable)
                >
            </div>
        </div>
    @endforeach
</div>
