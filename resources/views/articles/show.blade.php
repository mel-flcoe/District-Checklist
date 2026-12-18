@extends('layouts.app')

@section('title', $article->title)

@section('content')
    <p style="margin:0 0 0.75rem;">
        <a class="dc-link" href="{{ route('articles.index') }}">← All articles</a>
    </p>

    <article>
        @if ($thumbnailUrl)
            <img
                src="{{ $thumbnailUrl }}"
                alt=""
                style="width:100%;max-width:28rem;max-height:14rem;object-fit:cover;border-radius:8px;border:1px solid var(--dc-border);margin:0 0 1rem;"
            >
        @endif

        <h1 style="margin:0 0 0.5rem;font-size:clamp(1.35rem, 4vw, 1.85rem);letter-spacing:-0.02em;">
            {{ $article->title }}
        </h1>
        <p class="muted" style="margin:0 0 1.25rem;font-size:0.9rem;">
            {{ $audienceLabel }}
            @if ($article->published_at)
                · {{ $article->published_at->timezone(config('app.timezone'))->format('M d, Y g:i A') }}
            @endif
        </p>

        <div class="dc-article-body">
            {!! $article->body_html !!}
        </div>

        <form method="post" action="{{ route('articles.unread', $article) }}" style="margin-top:1.5rem;">
            @csrf
            <button class="dc-btn secondary" type="submit">Mark unread</button>
        </form>
    </article>
@endsection
