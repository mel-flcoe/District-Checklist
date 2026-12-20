@extends('layouts.app')

@section('title', $branding->organizationName())

@section('content')
    <div class="dc-home-counts" role="navigation" aria-label="Homepage counts">
        <a class="dc-home-count" href="#dc-home-articles">
            <span class="dc-home-count-value">{{ $unread_article_count }}</span>
            <span class="dc-home-count-label">Unread {{ \Illuminate\Support\Str::plural('article', $unread_article_count) }}</span>
        </a>
        <a class="dc-home-count" href="#dc-home-tasks">
            <span class="dc-home-count-value">{{ $pending_task_count }}</span>
            <span class="dc-home-count-label">Pending {{ \Illuminate\Support\Str::plural('task', $pending_task_count) }}</span>
        </a>
        @if ($has_past_due)
            <a class="dc-home-count dc-home-count--warn" href="#dc-home-tasks">
                <span class="dc-home-count-value" aria-hidden="true">!</span>
                <span class="dc-home-count-label">Past due tasks need attention</span>
            </a>
        @endif
    </div>

    <div class="dc-home-menu" style="margin:0 0 1.25rem;display:flex;gap:0.75rem;flex-wrap:wrap;">
        <a class="dc-link" href="{{ route('articles.index') }}">All articles</a>
        <a class="dc-link" href="{{ route('school.my-tasks') }}">Task history</a>
        @if (auth()->user()->canViewDistrictAdmin())
            <a class="dc-link" href="{{ route('admin.dashboard') }}">Admin</a>
        @endif
    </div>

    <div class="dc-home-grid {{ $show_tasks_section ? '' : 'dc-home-grid--articles-only' }}">
        @if ($show_tasks_section)
            <section id="dc-home-tasks" class="dc-home-panel">
                <h1 style="margin:0 0 0.35rem;font-size:1.35rem;">My tasks</h1>
                <p class="muted" style="margin:0 0 1rem;">Open items that need your action.</p>

                @foreach ($tasks as $task)
                    <div class="dc-home-item row-{{ $task['display_status'] }}">
                        <div>
                            <a class="dc-link" href="{{ route('school.tasks.show', $task['id']) }}"><strong>{{ $task['title'] }}</strong></a>
                            <div class="muted" style="font-size:0.85rem;margin-top:0.2rem;">
                                {{ $task['school']['name'] ?? '—' }} · Due {{ $task['due_date'] }}
                                <span class="badge {{ $task['display_status'] }}" style="margin-left:0.35rem;">{{ str_replace('_', ' ', $task['display_status']) }}</span>
                            </div>
                            @include('partials.task-weblinks-inline', ['weblinks' => $task['weblinks'] ?? []])
                        </div>
                        <div class="dc-home-item-actions">
                            <a class="dc-btn secondary" href="{{ route('school.tasks.show', $task['id']) }}">Open</a>
                            @if ($task['can_complete'])
                                @include('partials.task-confirm-form', [
                                    'action' => route('school.tasks.complete', $task['id']),
                                    'buttonLabel' => 'Complete',
                                    'confirmMessage' => 'Mark “'.$task['title'].'” complete?',
                                ])
                            @endif
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        <section id="dc-home-articles" class="dc-home-panel">
            <h1 style="margin:0 0 0.35rem;font-size:1.35rem;">Unread articles</h1>
            <p class="muted" style="margin:0 0 1rem;">New items for you. Open an article to read it.</p>

            @if (empty($articles))
                <p class="muted">No unread articles.</p>
            @else
                @foreach ($articles as $row)
                    <div class="dc-home-item dc-article-unread">
                        <div class="dc-home-article-row">
                            @if ($row['thumbnail_url'])
                                <a class="dc-home-thumb-link" href="{{ $row['url'] }}" aria-label="{{ $row['title'] }}">
                                    <img src="{{ $row['thumbnail_url'] }}" alt="" class="dc-home-thumb">
                                </a>
                            @endif
                            <div>
                                <a class="dc-link" href="{{ $row['url'] }}"><strong>{{ $row['title'] }}</strong></a>
                                @if ($row['teaser'] !== '')
                                    <p class="muted" style="margin:0.25rem 0 0;font-size:0.9rem;line-height:1.4;">{{ $row['teaser'] }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            @endif
        </section>
    </div>

    @push('head')
        <style>
            .dc-home-counts {
                display: flex;
                flex-wrap: wrap;
                gap: 0.65rem;
                margin: 0 0 1rem;
            }
            .dc-home-count {
                display: inline-flex;
                align-items: center;
                gap: 0.55rem;
                padding: 0.55rem 0.85rem;
                min-height: 2.75rem;
                border: 1px solid var(--dc-border);
                border-radius: 8px;
                background: rgba(255,255,255,0.8);
                text-decoration: none;
                color: inherit;
                font-weight: 600;
            }
            .dc-home-count:hover { border-color: var(--dc-accent); }
            .dc-home-count-value {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-width: 1.75rem;
                height: 1.75rem;
                padding: 0 0.35rem;
                border-radius: 6px;
                background: rgba(11, 95, 138, 0.12);
                color: var(--dc-accent);
                font-size: 0.95rem;
            }
            .dc-home-count--warn .dc-home-count-value {
                background: #fee2e2;
                color: var(--dc-danger);
            }
            .dc-home-count-label { font-size: 0.92rem; }
            .dc-home-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 1.25rem 1.5rem;
                align-items: start;
            }
            .dc-home-grid--articles-only { grid-template-columns: 1fr; }
            .dc-home-panel {
                background: rgba(255,255,255,0.72);
                border: 1px solid var(--dc-border);
                border-radius: 10px;
                padding: 1rem 1.1rem 1.15rem;
            }
            .dc-home-item {
                display: grid;
                gap: 0.65rem;
                padding: 0.85rem 0;
                border-bottom: 1px solid var(--dc-border);
            }
            .dc-home-item:last-child { border-bottom: none; }
            .dc-home-item-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 0.5rem;
            }
            .dc-home-article-row {
                display: grid;
                grid-template-columns: auto 1fr;
                gap: 0.75rem;
                align-items: start;
            }
            .dc-home-thumb-link {
                display: block;
                flex-shrink: 0;
                line-height: 0;
            }
            .dc-home-thumb {
                width: 6.75rem;
                height: 6.75rem;
                object-fit: cover;
                border-radius: 6px;
                border: 1px solid var(--dc-border);
                flex-shrink: 0;
            }
            .dc-home-article-row > div { min-width: 0; }
            @media (max-width: 860px) {
                .dc-home-grid { grid-template-columns: 1fr; }
            }
            @media (max-width: 640px) {
                .dc-home-thumb {
                    width: 5.75rem;
                    height: 5.75rem;
                }
            }
        </style>
    @endpush
@endsection
