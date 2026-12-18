@extends('layouts.app')

@section('title', 'Articles — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">Articles</h1>
    <p class="muted" style="max-width:40rem;">Create and publish district articles with role or all-users audience. Readers track unread separately.</p>

    @if ($canEditAdmin)
        <p style="margin:1rem 0;">
            <a class="dc-btn" href="{{ route('admin.articles.create') }}">New article</a>
        </p>
    @endif

    @if ($articles->isEmpty())
        <p class="muted">No articles yet.</p>
    @else
        <div class="dc-table-wrap" style="overflow-x:auto;">
            <table class="dc-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Audience</th>
                        <th>Status</th>
                        <th>Published</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($articles as $article)
                        <tr>
                            <td>
                                <strong>{{ $article->title }}</strong>
                                <div class="muted" style="font-size:0.85rem;">by {{ $article->createdBy?->display_name }}</div>
                            </td>
                            <td>
                                @if ($article->isAudienceAll())
                                    All users
                                @else
                                    Role: {{ $article->audienceRole?->name ?? '—' }}
                                @endif
                            </td>
                            <td>{{ $article->is_published ? 'Published' : 'Draft' }}</td>
                            <td>{{ $article->published_at?->timezone(config('app.timezone'))->format('M d, Y g:i A') ?? '—' }}</td>
                            <td>
                                @if ($canEditAdmin)
                                    <a class="dc-link" href="{{ route('admin.articles.edit', $article) }}">Edit</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
