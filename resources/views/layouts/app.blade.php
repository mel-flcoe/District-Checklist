<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php($branding = $branding ?? app(\App\Services\Branding::class))
    <title>@yield('title', $branding->applicationName())</title>
    <link rel="icon" href="{{ $branding->faviconUrl() }}">
    <style>
        :root {
            --dc-ink: #1a2332;
            --dc-muted: #5a6577;
            --dc-accent: #0b5f8a;
            --dc-surface: #f3f6f9;
            --dc-border: #d5dde6;
            --dc-danger: #9b1c1c;
            --dc-warn: #92400e;
            --dc-ok: #166534;
        }
        * { box-sizing: border-box; }
        html { max-width: 100%; overflow-x: clip; }
        body {
            margin: 0;
            font-family: "Source Sans 3", "Segoe UI", sans-serif;
            color: var(--dc-ink);
            background:
                radial-gradient(1200px 500px at 10% -10%, #d9eaf4 0%, transparent 55%),
                radial-gradient(900px 400px at 100% 0%, #e8f0e6 0%, transparent 50%),
                var(--dc-surface);
            min-height: 100vh;
            max-width: 100%;
            overflow-x: clip;
        }
        img, svg, video, iframe { max-width: 100%; height: auto; }
        .dc-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem 1rem;
            padding: 0.85rem 1rem;
            border-bottom: 1px solid var(--dc-border);
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(6px);
            flex-wrap: wrap;
        }
        .dc-brand {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            text-decoration: none;
            color: inherit;
            min-width: 0;
            flex: 1 1 auto;
        }
        .dc-brand img {
            height: 48px;
            width: auto;
            max-width: min(180px, 40vw);
            object-fit: contain;
            flex: 0 0 auto;
        }
        .dc-brand-name {
            font-size: clamp(1rem, 3.5vw, 1.25rem);
            font-weight: 700;
            letter-spacing: -0.02em;
            overflow-wrap: anywhere;
        }
        .dc-nav { display: flex; gap: 0.65rem 0.85rem; align-items: center; flex-wrap: wrap; }
        .dc-nav a.dc-link {
            color: var(--dc-accent);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.95rem;
            padding: 0.35rem 0.15rem;
            min-height: 2.5rem;
            display: inline-flex;
            align-items: center;
        }
        .dc-nav a.dc-link:hover { text-decoration: underline; }
        .dc-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.55rem 1rem;
            min-height: 2.75rem;
            border-radius: 6px;
            border: 1px solid var(--dc-accent);
            background: var(--dc-accent);
            color: #fff;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.95rem;
            cursor: pointer;
            touch-action: manipulation;
        }
        .dc-btn.secondary {
            background: transparent;
            color: var(--dc-accent);
        }
        .dc-btn:disabled { opacity: 0.55; cursor: not-allowed; }
        main { max-width: 1100px; margin: 0 auto; padding: 1.5rem 1rem 2.5rem; width: 100%; }
        main.wide { max-width: 1280px; }
        h1 { overflow-wrap: anywhere; }
        .dc-admin-nav {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem 1rem;
            margin: 0 0 1.5rem;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--dc-border);
        }
        .dc-admin-nav a {
            color: var(--dc-accent);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .dc-admin-nav a:hover { text-decoration: underline; }
        .dc-admin-nav a.active { color: var(--dc-ink); text-decoration: underline; }
        .tile-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(min(100%, 160px), 1fr));
            gap: 0.85rem;
            margin: 1.25rem 0 2rem;
        }
        .school-tile {
            display: block;
            text-decoration: none;
            color: inherit;
            border-radius: 8px;
            padding: 1rem;
            border: 2px solid transparent;
            min-height: 7.5rem;
        }
        .school-tile.green {
            background: #dcfce7;
            border-color: #86efac;
            color: var(--dc-ok);
        }
        .school-tile.red {
            background: #fee2e2;
            border-color: #fca5a5;
            color: var(--dc-danger);
        }
        .school-tile h3 {
            margin: 0 0 0.5rem;
            font-size: 1.05rem;
            letter-spacing: -0.01em;
            color: inherit;
        }
        .school-tile .counts { font-size: 0.9rem; line-height: 1.45; }
        .tile-grid.layout-rows {
            display: flex;
            flex-direction: column;
            gap: 0.65rem;
        }
        .tile-grid.layout-rows .school-tile {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            min-height: 0;
            padding: 0.85rem 1rem;
        }
        .tile-grid.layout-rows .school-tile h3 { margin: 0; }
        .tile-grid.layout-rows .school-tile .counts {
            display: flex;
            gap: 1.25rem;
            flex-wrap: wrap;
            text-align: right;
        }
        .dc-layout-toggle {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            align-items: center;
            margin: 0 0 1rem;
        }
        .dc-layout-toggle .dc-btn { padding: 0.35rem 0.75rem; font-size: 0.85rem; }
        .dc-table-wrap,
        .status-grid-wrap {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            margin-top: 1rem;
            border-radius: 8px;
        }
        .status-grid { min-width: 640px; }
        .dc-table-wrap > .dc-table { margin-top: 0; }
        .status-grid th.school-col { min-width: 7rem; }
        .check-row { display: flex; align-items: center; justify-content: flex-start; gap: 0.5rem; margin: 0.5rem 0; }
        .check-row[hidden] { display: none !important; }
        .check-row input { width: auto; max-width: none; }
        .check-row label { margin: 0; font-weight: 500; text-align: left; }
        .dc-inactive-toggle { margin: 1rem 0 0; }
        .dc-inactive-toggle .check-row { margin: 0; }
        .dc-toggle,
        .dc-form label.dc-toggle {
            display: inline-flex;
            align-items: center;
            gap: 0.65rem;
            cursor: pointer;
            font-weight: 500;
            margin: 0;
        }
        .dc-toggle input {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px;
            margin: 0;
        }
        .dc-toggle-track {
            display: inline-block;
            width: 2.4rem;
            height: 1.3rem;
            border-radius: 999px;
            background: #c5d0db;
            position: relative;
            flex: 0 0 auto;
            transition: background 0.15s ease;
        }
        .dc-toggle-track::after {
            content: "";
            position: absolute;
            top: 0.15rem;
            left: 0.15rem;
            width: 1rem;
            height: 1rem;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 2px rgba(26, 35, 50, 0.25);
            transition: transform 0.15s ease;
        }
        .dc-toggle input:checked + .dc-toggle-track { background: var(--dc-accent); }
        .dc-toggle input:checked + .dc-toggle-track::after { transform: translateX(1.1rem); }
        .dc-toggle input:focus-visible + .dc-toggle-track { outline: 2px solid var(--dc-accent); outline-offset: 2px; }
        .dc-toggle input:disabled + .dc-toggle-track { opacity: 0.55; }
        .dc-toggle input:disabled ~ .dc-toggle-text { color: var(--dc-muted); }
        .dc-sort { color: inherit; text-decoration: none; }
        .dc-sort:hover { text-decoration: underline; }
        .dc-table a.dc-link { color: var(--dc-accent); text-decoration: none; font-weight: 600; }
        .dc-table a.dc-link:hover { text-decoration: underline; }
        .dc-table a.dc-school-name { color: var(--dc-accent); text-decoration: none; font-weight: 400; }
        .dc-table a.dc-school-name--active { font-weight: 700; }
        .dc-table a.dc-school-name:hover { text-decoration: underline; }
        .dc-past-due-warning-icon { vertical-align: middle; margin-right: 0.35rem; }
        .dc-past-due-due-date { color: var(--dc-danger); font-weight: 600; }
        .dc-detail {
            display: grid;
            gap: 0.65rem;
            margin: 1rem 0 1.25rem;
            max-width: 36rem;
        }
        .dc-detail div { display: grid; grid-template-columns: minmax(5.5rem, 8.5rem) 1fr; gap: 0.5rem 0.75rem; }
        .dc-detail dt { font-weight: 700; }
        .dc-detail dd { margin: 0; overflow-wrap: anywhere; }
        .dc-task-description img,
        .dc-task-description table,
        .dc-task-description pre,
        .dc-task-description iframe {
            max-width: 100%;
        }
        .dc-task-description table { display: block; overflow-x: auto; }
        .dc-task-description pre { overflow-x: auto; white-space: pre-wrap; }
        .dc-form .check-row input[type="checkbox"] {
            width: auto;
            max-width: none;
            margin: 0;
            flex: 0 0 auto;
        }
        .school-checks {
            display: grid;
            gap: 0.12rem;
            max-width: 32rem;
            margin: 0.35rem 0 0;
            justify-items: start;
            text-align: left;
        }
        .school-checks .check-row {
            margin: 0.08rem 0;
            justify-content: flex-start;
            line-height: 1.2;
        }
        .school-checks .check-row label { font-size: 0.95rem; }
        .role-checks {
            display: grid;
            gap: 0.12rem;
            max-width: 32rem;
            width: 100%;
            margin: 0.35rem 0 0;
            justify-items: start;
            text-align: left;
        }
        .role-checks .check-row {
            margin: 0.08rem 0;
            justify-content: flex-start;
            line-height: 1.2;
            min-height: 2.5rem;
            width: 100%;
            max-width: 32rem;
        }
        .role-checks .check-row label { font-size: 0.95rem; }
        .role-checks .check-row input[type="checkbox"] {
            width: 1.15rem;
            height: 1.15rem;
        }
        @media print {
            .dc-header, .dc-admin-nav, .no-print { display: none !important; }
            body { background: #fff; }
            main { max-width: none; padding: 0; }
        }
        .flash {
            padding: 0.75rem 1rem;
            border-radius: 6px;
            margin-bottom: 1rem;
            border: 1px solid #f0b4b4;
            background: #fde8e8;
            color: #7a1f1f;
        }
        .flash.ok {
            background: #e8f6ee;
            border-color: #a7d7b8;
            color: var(--dc-ok);
        }
        .dc-table {
            width: 100%;
            border-collapse: collapse;
            background: rgba(255,255,255,0.72);
            border: 1px solid var(--dc-border);
            border-radius: 8px;
            overflow: hidden;
        }
        .dc-table th, .dc-table td {
            text-align: left;
            padding: 0.75rem 0.85rem;
            border-bottom: 1px solid var(--dc-border);
            vertical-align: top;
            font-size: 0.95rem;
        }
        .dc-table th {
            background: rgba(11, 95, 138, 0.08);
            font-weight: 700;
        }
        .dc-table tr:last-child td { border-bottom: none; }
        .badge {
            display: inline-block;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            text-transform: uppercase;
            padding: 0.2rem 0.45rem;
            border-radius: 4px;
            border: 1px solid transparent;
        }
        .badge.past_due { color: #fff; background: var(--dc-danger); border-color: var(--dc-danger); }
        .badge.due_soon { color: var(--dc-warn); background: #fef3c7; border-color: #f6d889; }
        .badge.pending { color: var(--dc-muted); background: #eef2f6; border-color: var(--dc-border); }
        .badge.completed { color: var(--dc-ok); background: #dcfce7; border-color: #86efac; }
        .badge.cancelled { color: var(--dc-muted); background: #f3f4f6; border-color: var(--dc-border); }
        .row-past_due td { background: rgba(155, 28, 28, 0.06); }
        .muted { color: var(--dc-muted); }
        .dc-form label { display: block; font-weight: 600; margin: 0.85rem 0 0.35rem; }
        .dc-form input, .dc-form select, .dc-form textarea,
        select {
            width: 100%;
            max-width: 32rem;
            padding: 0.65rem 0.75rem;
            min-height: 2.75rem;
            border: 1px solid var(--dc-border);
            border-radius: 6px;
            font: inherit;
            background: #fff;
        }
        .dc-form textarea { min-height: 6rem; }
        .dc-form .actions { margin-top: 1.25rem; display: flex; gap: 0.75rem; flex-wrap: wrap; }
        .error-list { color: var(--dc-danger); margin: 0 0 1rem; padding-left: 1.2rem; }
        .dc-help, .dc-overview {
            max-width: 42rem;
            line-height: 1.55;
            overflow-wrap: anywhere;
        }
        .dc-help h1, .dc-overview h1 {
            margin-top: 0;
            font-size: clamp(1.45rem, 4vw, 1.75rem);
            letter-spacing: -0.02em;
        }
        .dc-help h2, .dc-overview h2 { font-size: 1.2rem; margin: 1.4rem 0 0.4rem; }
        .dc-help p, .dc-overview p { margin: 0 0 0.85rem; }
        .dc-help ul, .dc-help-guides { padding-left: 1.2rem; }
        .dc-help li, .dc-help-guides li { margin: 0 0 0.55rem; }
        .dc-help-nav {
            display: flex;
            flex-wrap: wrap;
            gap: 0.55rem 1rem;
            margin: 0 0 1.15rem;
        }
        .dc-help-nav a[aria-current="page"] { color: var(--dc-ink); text-decoration: underline; }
        .dc-help .dc-table-wrap { max-width: 100%; }
        .dc-help-access {
            padding: 0.75rem 0.9rem;
            border: 1px solid var(--dc-border);
            border-radius: 8px;
            background: rgba(255,255,255,0.72);
        }
        .dc-overview {
            max-width: 46rem;
            margin: 0 0 1.5rem;
            padding: 1rem 1.05rem 0.35rem;
            border: 1px solid var(--dc-border);
            border-radius: 10px;
            background: rgba(255,255,255,0.72);
        }
        .dc-article-body { line-height: 1.55; max-width: 48rem; overflow-wrap: anywhere; }
        .dc-article-body img { max-width: 100%; height: auto; }
        .dc-article-body img.dc-img-left { float: left; margin: 0 1rem 0.75rem 0; max-width: min(100%, 320px); }
        .dc-article-body img.dc-img-right { float: right; margin: 0 0 0.75rem 1rem; max-width: min(100%, 320px); }
        .dc-article-body img.dc-img-center { display: block; margin: 0.75rem auto; float: none; }
        .dc-article-card {
            display: grid;
            grid-template-columns: 8rem 1fr;
            gap: 0.9rem;
            padding: 0.85rem 0;
            border-bottom: 1px solid var(--dc-border);
            align-items: start;
        }
        .dc-article-card > div { min-width: 0; }
        .dc-article-thumb-link {
            display: block;
            line-height: 0;
        }
        .dc-article-card img,
        .dc-article-thumb {
            width: 8rem;
            height: 8rem;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid var(--dc-border);
            background: #fff;
        }
        .dc-article-thumb--empty {
            border-style: dashed;
            background: rgba(255,255,255,0.6);
        }
        .dc-article-card h2 {
            margin: 0 0 0.25rem;
            font-size: 1.05rem;
            overflow-wrap: anywhere;
        }
        .dc-article-unread { font-weight: 700; }
        .tox-tinymce { max-width: 100% !important; }
        @media (max-width: 640px) {
            .dc-header { padding: 0.75rem 0.85rem; }
            main { padding: 1.15rem 0.85rem 2rem; }
            .dc-brand img { height: 40px; }
            .dc-nav { width: 100%; }
            .dc-detail div { grid-template-columns: 1fr; gap: 0.15rem; }
            .dc-form input, .dc-form select, .dc-form textarea, select { max-width: none; }
            .dc-article-card { grid-template-columns: 6.5rem 1fr; gap: 0.75rem; }
            .dc-article-card img,
            .dc-article-thumb { width: 6.5rem; height: 6.5rem; }
            .dc-table-wrap > .dc-table:not(.dc-table--stack) { min-width: 36rem; }
            .dc-table--stack,
            .dc-table--stack thead,
            .dc-table--stack tbody,
            .dc-table--stack th,
            .dc-table--stack td,
            .dc-table--stack tr {
                display: block;
            }
            .dc-table--stack { min-width: 0; border: 0; background: transparent; overflow: visible; }
            .dc-table--stack thead { display: none; }
            .dc-table--stack tr {
                border: 1px solid var(--dc-border);
                border-radius: 8px;
                background: rgba(255,255,255,0.85);
                margin: 0 0 0.75rem;
                padding: 0.65rem 0.75rem;
            }
            .dc-table--stack td {
                border: none;
                padding: 0.3rem 0;
                display: grid;
                grid-template-columns: minmax(5.5rem, 35%) 1fr;
                gap: 0.5rem;
                align-items: start;
            }
            .dc-table--stack td[data-label]::before {
                content: attr(data-label);
                font-weight: 700;
                color: var(--dc-muted);
                font-size: 0.82rem;
                text-transform: uppercase;
                letter-spacing: 0.02em;
            }
            .dc-table--stack td:not([data-label]),
            .dc-table--stack td[data-label=""] {
                grid-template-columns: 1fr;
            }
            .dc-table--stack td .dc-btn { width: 100%; }
            .status-grid-wrap .status-grid { display: table; width: 100%; }
            .status-grid-wrap .status-grid thead { display: table-header-group; }
            .status-grid-wrap .status-grid tbody { display: table-row-group; }
            .status-grid-wrap .status-grid tr { display: table-row; }
            .status-grid-wrap .status-grid th,
            .status-grid-wrap .status-grid td { display: table-cell; }
        }
    </style>
    @stack('head')
</head>
<body>
    @php($branding = $branding ?? app(\App\Services\Branding::class))
    @php($navCaps = auth()->check() ? app(\App\Services\Tasks\UserAuthorization::class)->capabilities(auth()->user()) : null)
    <header class="dc-header">
        <a class="dc-brand" href="{{ route('home') }}">
            <img src="{{ $branding->logoUrl() }}" alt="{{ $branding->logoAlt() }}">
            <span class="dc-brand-name">{{ $branding->applicationName() }}</span>
        </a>
        <nav class="dc-nav">
            @auth
                <a class="dc-link" href="{{ route('articles.index') }}">Articles</a>
                <a class="dc-link" href="{{ route('school.my-tasks') }}">My tasks</a>
                @if ($navCaps['can_view_school_status'] || $navCaps['can_view_district_admin'])
                    <a class="dc-link" href="{{ route('school.status') }}">School status</a>
                @endif
                @if ($navCaps['can_create_school_tasks'] && ! $navCaps['is_district_view'])
                    <a class="dc-link" href="{{ route('school.tasks.create') }}">Create task</a>
                @endif
                @if ($navCaps['can_view_district_admin'])
                    <a class="dc-link" href="{{ route('admin.dashboard') }}">Admin</a>
                @endif
                <a class="dc-link" href="{{ route('help.index') }}">Help</a>
                <span style="color: var(--dc-muted); font-size: 0.95rem;">
                    {{ auth()->user()->display_name }}
                    @if (filled(auth()->user()->title))
                        · {{ auth()->user()->title }}
                    @endif
                </span>
                <form method="post" action="{{ route('auth.logout') }}">
                    @csrf
                    <button class="dc-btn secondary" type="submit">Sign out</button>
                </form>
            @else
                <a class="dc-btn" href="{{ route('auth.entra.redirect') }}">Sign in with Microsoft</a>
            @endauth
        </nav>
    </header>

    <main>
        @if (session('error'))
            <div class="flash">{{ session('error') }}</div>
        @endif
        @if (session('status'))
            <div class="flash ok">{{ session('status') }}</div>
        @endif
        @yield('content')
    </main>
</body>
</html>
