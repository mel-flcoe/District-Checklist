@extends('layouts.app')

@section('title', ($mode === 'create' ? 'New article' : 'Edit article').' — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">
        {{ $mode === 'create' ? 'New article' : 'Edit article' }}
    </h1>
    <p class="muted" style="max-width:42rem;">
        Paste from Word or Copilot is cleaned automatically (keeps bold, headings, lists, links).
        Body images must be uploaded (5&nbsp;MB max each); URL hotlinks are removed on save.
    </p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form
        class="dc-form"
        method="post"
        action="{{ $mode === 'create' ? route('admin.articles.store') : route('admin.articles.update', $article) }}"
        enctype="multipart/form-data"
    >
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif

        <label for="title">Title</label>
        <input id="title" name="title" type="text" maxlength="200" value="{{ old('title', $article->title) }}" required @disabled(! $canEditAdmin)>

        <label for="body_html">Body</label>
        <textarea id="body_html" name="body_html" rows="12" @disabled(! $canEditAdmin)>{{ old('body_html', $article->body_html) }}</textarea>
        @if ($canEditAdmin)
            <p style="margin:0.5rem 0 0;display:flex;gap:0.5rem;flex-wrap:wrap;">
                <button class="dc-btn secondary" type="button" id="dc-clean-paste">Clean pasted HTML</button>
            </p>
            <p class="muted" style="margin-top:0.35rem;">Cleanup also runs automatically on paste. Use the button to re-clean the whole body.</p>
        @endif

        <label for="audience">Audience</label>
        <select id="audience" name="audience" required @disabled(! $canEditAdmin)>
            <option value="all" @selected(old('audience', $article->audience) === 'all')>All users</option>
            <option value="role" @selected(old('audience', $article->audience) === 'role')>Specific role</option>
        </select>

        <div id="audience-role-wrap" style="{{ old('audience', $article->audience) === 'role' ? '' : 'display:none;' }}">
            <label for="audience_role_id">Role</label>
            <select id="audience_role_id" name="audience_role_id" @disabled(! $canEditAdmin)>
                <option value="">Select a role</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->id }}" @selected((int) old('audience_role_id', $article->audience_role_id) === (int) $role->id)>
                        {{ $role->name }} ({{ $role->scope }})
                    </option>
                @endforeach
            </select>
        </div>

        <label for="thumbnail_upload">Article thumbnail (optional)</label>
        <input id="thumbnail_upload" name="thumbnail_upload" type="file" accept="image/*" @disabled(! $canEditAdmin)>
        <p class="muted" style="margin-top:0.35rem;">
            If omitted, the settings default thumbnail is used when one is configured.
            @if ($defaultThumbnailUrl)
                <a class="dc-link" href="{{ $defaultThumbnailUrl }}" target="_blank" rel="noopener">View default</a>
            @endif
        </p>
        @if ($article->thumbnail_path)
            <label class="dc-toggle" style="margin-top:0.75rem;">
                <input type="checkbox" name="clear_thumbnail" value="1" @disabled(! $canEditAdmin)>
                <span class="dc-toggle-track" aria-hidden="true"></span>
                <span class="dc-toggle-text">Remove current thumbnail</span>
            </label>
        @endif

        <label class="dc-toggle" style="margin-top:1rem;">
            <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $article->is_published)) @disabled(! $canEditAdmin)>
            <span class="dc-toggle-track" aria-hidden="true"></span>
            <span class="dc-toggle-text">Published</span>
        </label>

        <div class="actions">
            @if ($canEditAdmin)
                <button class="dc-btn" type="submit">Save article</button>
                <button class="dc-btn secondary" type="submit" name="publish" value="1">Save and Publish</button>
            @endif
            <a class="dc-btn secondary" href="{{ route('admin.articles.index') }}">Cancel</a>
            @if ($mode === 'edit' && $canEditAdmin)
                <button
                    class="dc-btn secondary"
                    type="submit"
                    form="dc-article-delete"
                    onclick="return confirm('Delete this article?')"
                >Delete</button>
            @endif
        </div>
    </form>

    @if ($mode === 'edit' && $canEditAdmin)
        <form id="dc-article-delete" method="post" action="{{ route('admin.articles.destroy', $article) }}" style="display:none;">
            @csrf
            @method('DELETE')
        </form>
    @endif

    @if ($canEditAdmin)
        @include('partials.article-html-editor', [
            'selector' => '#body_html',
            'uploadUrl' => route('admin.articles.images.store'),
            'height' => 360,
        ])
        <script>
            (function () {
                const audience = document.getElementById('audience');
                const wrap = document.getElementById('audience-role-wrap');
                const sync = () => {
                    wrap.style.display = audience.value === 'role' ? '' : 'none';
                };
                audience.addEventListener('change', sync);
                sync();
            })();
        </script>
    @endif
@endsection
