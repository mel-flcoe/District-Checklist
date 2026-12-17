@extends('layouts.app')

@section('title', 'Branding — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">Branding</h1>
    <p class="muted" style="max-width:40rem;line-height:1.5;">
        Logo appears in the app header and email templates. Favicon is the browser tab icon.
        Uploaded files are saved as <code>storage/branding/…</code> and served at that URL under the site root.
        No secrets belong here.
    </p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div style="margin:1rem 0 1.5rem;padding:1rem;border:1px solid var(--dc-border);border-radius:8px;background:rgba(255,255,255,0.7);max-width:28rem;">
        <div class="muted" style="font-size:0.85rem;margin-bottom:0.5rem;">Current logo preview</div>
        <img src="{{ $logoUrl }}" alt="{{ $branding->logoAlt() }}" style="max-height:72px;max-width:100%;object-fit:contain;">
        <div class="muted" style="font-size:0.85rem;margin-top:0.65rem;word-break:break-all;">{{ $logoPath }}</div>
    </div>

    <div style="margin:1rem 0 1.5rem;padding:1rem;border:1px solid var(--dc-border);border-radius:8px;background:rgba(255,255,255,0.7);max-width:28rem;">
        <div class="muted" style="font-size:0.85rem;margin-bottom:0.5rem;">Current favicon preview</div>
        <img src="{{ $faviconUrl }}" alt="Favicon" style="max-height:32px;max-width:32px;object-fit:contain;">
        <div class="muted" style="font-size:0.85rem;margin-top:0.65rem;word-break:break-all;">{{ $faviconPath }}</div>
    </div>

    <form class="dc-form" method="post" action="{{ route('admin.branding.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <label for="logo_upload">Upload logo image</label>
        <input id="logo_upload" name="logo_upload" type="file" accept="image/*" @disabled(! $canEditAdmin)>

        <label for="logo_path">Or set path / URL</label>
        <input id="logo_path" name="logo_path" type="text" maxlength="500" value="{{ old('logo_path', $logoPath) }}" placeholder="images/logo-placeholder.svg or https://…" @disabled(! $canEditAdmin)>

        <label for="favicon_upload">Upload favicon</label>
        <input id="favicon_upload" name="favicon_upload" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml,image/x-icon,.ico" @disabled(! $canEditAdmin)>

        <label for="favicon_path">Or set favicon path / URL</label>
        <input id="favicon_path" name="favicon_path" type="text" maxlength="500" value="{{ old('favicon_path', $faviconPath) }}" placeholder="images/logo-placeholder.svg or https://…" @disabled(! $canEditAdmin)>

        <div class="actions">
            @if ($canEditAdmin)
                <button class="dc-btn" type="submit">Save branding</button>
            @endif
            <a class="dc-btn secondary" href="{{ route('admin.dashboard') }}">Cancel</a>
        </div>
    </form>
@endsection
