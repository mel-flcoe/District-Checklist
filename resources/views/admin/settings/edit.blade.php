@extends('layouts.app')

@section('title', 'Settings — '.$branding->applicationName())

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">Settings</h1>
    <p class="muted" style="max-width:40rem;line-height:1.5;">
        Application name, display terms, organization branding, daily digest email intro, materialize schedule, and send schedule.
        Uploaded logos are saved as <code>storage/branding/…</code>.
    </p>

    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif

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

    <form class="dc-form" method="post" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" style="max-width:48rem;">
        @csrf
        @method('PUT')

        <label for="application_name">Application name</label>
        <input id="application_name" name="application_name" type="text" maxlength="200" value="{{ old('application_name', $applicationName) }}" required @disabled(! $canEditAdmin)>
        <p class="muted" style="margin-top:0.35rem;">Shown in the browser tab title and beside the logo in the header.</p>

        <label for="school_district_term">“School district” display term</label>
        <input id="school_district_term" name="school_district_term" type="text" maxlength="100" value="{{ old('school_district_term', $schoolDistrictTerm) }}" required @disabled(! $canEditAdmin)>
        <p class="muted" style="margin-top:0.35rem;">Replaces the phrase “School district” in the UI (labels and headings).</p>

        <label for="organization_name">Organization name</label>
        <input id="organization_name" name="organization_name" type="text" maxlength="200" value="{{ old('organization_name', $organizationName) }}" required @disabled(! $canEditAdmin)>
        <p class="muted" style="margin-top:0.35rem;">Used in digest emails and related branding copy.</p>

        <label for="digest_intro_html">Digest email introduction (HTML)</label>
        <textarea id="digest_intro_html" name="digest_intro_html" rows="6" @disabled(! $canEditAdmin)>{{ old('digest_intro_html', $introHtml) }}</textarea>
        <p class="muted" style="margin-top:0.35rem;">Appears below the greeting in daily task digests.</p>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;max-width:28rem;">
            <div>
                <label for="digest_send_time">Daily digest send time</label>
                <input id="digest_send_time" name="digest_send_time" type="time" value="{{ old('digest_send_time', $sendTime) }}" required @disabled(! $canEditAdmin)>
            </div>
            <div>
                <label for="materialize_time">Materialize tasks time</label>
                <input id="materialize_time" name="materialize_time" type="time" value="{{ old('materialize_time', $materializeTime) }}" required @disabled(! $canEditAdmin)>
            </div>
        </div>
        <p class="muted" style="margin-top:0.35rem;max-width:40rem;">
            Materialize runs <code>dc:materialize-tasks</code> once per day at this time in the time zone below (default 05:15 America/New_York).
        </p>

        <label for="digest_timezone">Time zone</label>
        <select id="digest_timezone" name="digest_timezone" required @disabled(! $canEditAdmin) style="max-width:28rem;">
            @foreach ($timezones as $tz)
                <option value="{{ $tz }}" @selected(old('digest_timezone', $timezone) === $tz)>{{ $tz }}</option>
            @endforeach
        </select>
        <p class="muted" style="margin-top:0.35rem;">Shared by digest send and materialize.</p>

        <label for="logo_upload">Upload logo image</label>
        <input id="logo_upload" name="logo_upload" type="file" accept="image/*" @disabled(! $canEditAdmin)>

        <label for="favicon_upload">Upload favicon</label>
        <input id="favicon_upload" name="favicon_upload" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml,image/x-icon,.ico" @disabled(! $canEditAdmin)>

        <label for="article_default_thumbnail_upload">Default article thumbnail</label>
        <input id="article_default_thumbnail_upload" name="article_default_thumbnail_upload" type="file" accept="image/*" @disabled(! $canEditAdmin)>
        <p class="muted" style="margin-top:0.35rem;max-width:40rem;">
            Used when an article has no thumbnail of its own (lists and homepage).
        </p>
        @if ($articleDefaultThumbnailUrl ?? null)
            <div style="margin:0.75rem 0;padding:0.85rem;border:1px solid var(--dc-border);border-radius:8px;background:rgba(255,255,255,0.7);max-width:16rem;">
                <img src="{{ $articleDefaultThumbnailUrl }}" alt="Default article thumbnail" style="max-width:100%;max-height:7rem;object-fit:cover;border-radius:4px;">
                <div class="muted" style="font-size:0.8rem;margin-top:0.5rem;word-break:break-all;">{{ $articleDefaultThumbnailPath }}</div>
            </div>
            <label class="dc-toggle" style="margin-top:0.5rem;">
                <input type="checkbox" name="clear_article_default_thumbnail" value="1" @disabled(! $canEditAdmin)>
                <span class="dc-toggle-track" aria-hidden="true"></span>
                <span class="dc-toggle-text">Remove default article thumbnail</span>
            </label>
        @endif

        <div class="actions">
            @if ($canEditAdmin)
                <button class="dc-btn" type="submit">Save settings</button>
            @endif
            <a class="dc-btn secondary" href="{{ route('admin.settings.digest-preview', ['scenario' => 'upcoming']) }}" target="_blank" rel="noopener">Preview digest (no past due)</a>
            <a class="dc-btn secondary" href="{{ route('admin.settings.digest-preview', ['scenario' => 'past-due']) }}" target="_blank" rel="noopener">Preview digest (past due)</a>
            <a class="dc-btn secondary" href="{{ route('admin.settings.digest-preview', ['scenario' => 'school-status']) }}" target="_blank" rel="noopener">Preview school-status list</a>
            <a class="dc-btn secondary" href="{{ route('admin.settings.digest-preview', ['scenario' => 'combined']) }}" target="_blank" rel="noopener">Preview full user digest</a>
            <a class="dc-btn secondary" href="{{ route('admin.dashboard') }}">Cancel</a>
        </div>
    </form>

    @if ($canEditAdmin)
        <script src="https://cdn.jsdelivr.net/npm/tinymce@7/tinymce.min.js"></script>
        <script>
            tinymce.init({
                selector: '#digest_intro_html',
                menubar: false,
                plugins: 'link lists',
                toolbar: 'undo redo | bold italic underline | bullist numlist | link',
                height: 200,
                branding: false,
            });
        </script>
    @endif
@endsection