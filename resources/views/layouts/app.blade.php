<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('branding.organization_name'))</title>
    <style>
        :root {
            --dc-ink: #1a2332;
            --dc-muted: #5a6577;
            --dc-accent: #0b5f8a;
            --dc-surface: #f3f6f9;
            --dc-border: #d5dde6;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: "Source Sans 3", "Segoe UI", sans-serif;
            color: var(--dc-ink);
            background:
                radial-gradient(1200px 500px at 10% -10%, #d9eaf4 0%, transparent 55%),
                radial-gradient(900px 400px at 100% 0%, #e8f0e6 0%, transparent 50%),
                var(--dc-surface);
            min-height: 100vh;
        }
        .dc-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--dc-border);
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(6px);
        }
        .dc-brand {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            text-decoration: none;
            color: inherit;
        }
        .dc-brand img {
            height: 48px;
            width: auto;
            max-width: 180px;
            object-fit: contain;
        }
        .dc-brand-name {
            font-size: 1.25rem;
            font-weight: 700;
            letter-spacing: -0.02em;
        }
        .dc-nav { display: flex; gap: 0.75rem; align-items: center; }
        .dc-btn {
            display: inline-block;
            padding: 0.5rem 0.9rem;
            border-radius: 6px;
            border: 1px solid var(--dc-accent);
            background: var(--dc-accent);
            color: #fff;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.95rem;
        }
        .dc-btn.secondary {
            background: transparent;
            color: var(--dc-accent);
        }
        main { max-width: 880px; margin: 0 auto; padding: 2rem 1.5rem 3rem; }
        .flash {
            padding: 0.75rem 1rem;
            border-radius: 6px;
            margin-bottom: 1rem;
            background: #fde8e8;
            color: #7a1f1f;
            border: 1px solid #f0b4b4;
        }
    </style>
    @stack('head')
</head>
<body>
    @php($branding = $branding ?? app(\App\Services\Branding::class))
    <header class="dc-header">
        <a class="dc-brand" href="{{ route('home') }}">
            <img src="{{ $branding->logoUrl() }}" alt="{{ $branding->logoAlt() }}">
            <span class="dc-brand-name">{{ $branding->organizationName() }}</span>
        </a>
        <nav class="dc-nav">
            @auth
                <span style="color: var(--dc-muted); font-size: 0.95rem;">{{ auth()->user()->display_name }}</span>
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
        @yield('content')
    </main>
</body>
</html>
