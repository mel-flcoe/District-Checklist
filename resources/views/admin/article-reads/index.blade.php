@extends('layouts.app')

@section('title', 'Article reads — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">Article reads</h1>
    <p class="muted" style="max-width:42rem;line-height:1.5;">
        Read history by user or by article. Marking an article unread does not erase earlier reads.
        The article view also lists audience users who have not currently read it.
    </p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="dc-layout-toggle" role="tablist" aria-label="Article read views">
        <a class="dc-btn {{ $filters['view'] === 'user' ? '' : 'secondary' }}" href="{{ route('admin.article-reads.index', array_filter(['view' => 'user', 'user_id' => $filters['user_id']])) }}">By user</a>
        <a class="dc-btn {{ $filters['view'] === 'article' ? '' : 'secondary' }}" href="{{ route('admin.article-reads.index', array_filter(['view' => 'article', 'article_id' => $filters['article_id']])) }}">By article</a>
    </div>

    @if ($filters['view'] === 'user')
        <form class="dc-form" method="get" action="{{ route('admin.article-reads.index') }}">
            <input type="hidden" name="view" value="user">
            <label for="user_id">User</label>
            <select id="user_id" name="user_id">
                <option value="">Select a user</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected((int) ($filters['user_id'] ?? 0) === (int) $user->id)>
                        {{ $user->first_name }} {{ $user->last_name }} ({{ $user->email }})
                    </option>
                @endforeach
            </select>
            <div class="actions">
                <button class="dc-btn" type="submit">Show reads</button>
                <a class="dc-btn secondary" href="{{ route('admin.article-reads.export', request()->query()) }}">Export CSV</a>
            </div>
        </form>

        @if ($selectedUser)
            <h2 style="font-size:1.15rem;margin:2rem 0 0.5rem;">{{ $selectedUser->first_name }} {{ $selectedUser->last_name }}</h2>
            <div class="dc-table-wrap" role="region" aria-label="Article reads by user" tabindex="0">
                <table class="dc-table dc-table--stack">
                    <thead>
                        <tr>
                            <th>Article</th>
                            <th>Last read</th>
                            <th>Currently unread</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($userRows as $row)
                            <tr>
                                <td data-label="Article">{{ $row['article']->title }}</td>
                                <td data-label="Last read">{{ $query->formatDateTime($row['last_read_at']) }}</td>
                                <td data-label="Currently unread">{{ $row['currently_unread'] ? 'Yes' : 'No' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="muted">This user has no article reads.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <p class="muted">Choose a user to see articles they have read.</p>
        @endif
    @else
        <form class="dc-form" method="get" action="{{ route('admin.article-reads.index') }}">
            <input type="hidden" name="view" value="article">
            <label for="article_id">Article</label>
            <select id="article_id" name="article_id">
                <option value="">Select an article</option>
                @foreach ($articles as $article)
                    <option value="{{ $article->id }}" @selected((int) ($filters['article_id'] ?? 0) === (int) $article->id)>
                        {{ $article->title }}
                    </option>
                @endforeach
            </select>
            <div class="actions">
                <button class="dc-btn" type="submit">Show readers</button>
                <a class="dc-btn secondary" href="{{ route('admin.article-reads.export', request()->query()) }}">Export CSV</a>
            </div>
        </form>

        @if ($selectedArticle)
            <h2 style="font-size:1.15rem;margin:2rem 0 0.5rem;">{{ $selectedArticle->title }}</h2>
            <p class="muted">
                Audience:
                @if ($selectedArticle->isAudienceAll())
                    All users
                @else
                    Role: {{ $selectedArticle->audienceRole?->name ?? '—' }}
                @endif
            </p>

            <h3 style="font-size:1.05rem;margin:1.25rem 0 0.5rem;">Users who have read</h3>
            <div class="dc-table-wrap" role="region" aria-label="Users who have read" tabindex="0">
                <table class="dc-table dc-table--stack">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                            <th>Last read</th>
                            <th>Currently unread</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($readers as $row)
                            <tr>
                                <td data-label="User">{{ $row['user']->first_name }} {{ $row['user']->last_name }}</td>
                                <td data-label="Email">{{ $row['user']->email }}</td>
                                <td data-label="Last read">{{ $query->formatDateTime($row['last_read_at']) }}</td>
                                <td data-label="Currently unread">{{ $row['currently_unread'] ? 'Yes' : 'No' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="muted">No one has read this article.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <h3 style="font-size:1.05rem;margin:1.25rem 0 0.5rem;">Audience users who have not read</h3>
            <div class="dc-table-wrap" role="region" aria-label="Audience users who have not read" tabindex="0">
                <table class="dc-table dc-table--stack">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($unreadAudience as $user)
                            <tr>
                                <td data-label="User">{{ $user->first_name }} {{ $user->last_name }}</td>
                                <td data-label="Email">{{ $user->email }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2" class="muted">Every audience user has a current read receipt.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <p class="muted">Choose an article to see who has read it and who in the audience has not.</p>
        @endif
    @endif
@endsection
