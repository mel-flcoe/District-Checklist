@extends('layouts.app')

@section('title', 'Articles')

@section('content')
    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">Articles</h1>
    <p class="muted" style="max-width:40rem;">
        @if ($unreadCount > 0)
            You have {{ $unreadCount }} unread {{ \Illuminate\Support\Str::plural('article', $unreadCount) }}.
        @else
            You are caught up — no unread articles.
        @endif
    </p>

    @if (empty($articles))
        <p class="muted">No articles are available for you yet.</p>
    @else
        <div class="dc-article-list">
            @foreach ($articles as $row)
                <article class="dc-article-card {{ $row['is_read'] ? '' : 'dc-article-unread' }}">
                    <a class="dc-article-thumb-link" href="{{ $row['url'] }}" aria-label="{{ $row['title'] }}">
                        @if ($row['thumbnail_url'])
                            <img class="dc-article-thumb" src="{{ $row['thumbnail_url'] }}" alt="">
                        @else
                            <div class="dc-article-thumb dc-article-thumb--empty" aria-hidden="true"></div>
                        @endif
                    </a>
                    <div>
                        <h2>
                            <a class="dc-link" href="{{ $row['url'] }}">{{ $row['title'] }}</a>
                            @unless ($row['is_read'])
                                <span class="badge pending" style="margin-left:0.35rem;">Unread</span>
                            @endunless
                        </h2>
                        @if ($row['teaser'] !== '')
                            <p class="muted" style="margin:0.25rem 0;font-size:0.9rem;line-height:1.4;">{{ $row['teaser'] }}</p>
                        @endif
                        <p class="muted" style="margin:0.35rem 0 0;font-size:0.82rem;">
                            {{ $row['audience_label'] }}
                            @if ($row['published_at'])
                                · {{ \Carbon\Carbon::parse($row['published_at'])->timezone(config('app.timezone'))->format('M d, Y') }}
                            @endif
                        </p>
                        @if ($row['is_read'])
                            <form method="post" action="{{ route('articles.unread', $row['id']) }}" style="margin-top:0.5rem;">
                                @csrf
                                <button class="dc-btn secondary" type="submit" style="min-height:2.25rem;padding:0.35rem 0.75rem;font-size:0.85rem;">Mark unread</button>
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif
@endsection
