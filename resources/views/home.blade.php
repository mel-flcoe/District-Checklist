@extends('layouts.app')

@section('title', $branding->applicationName())

@section('content')
    <h1 style="margin-top:0;font-size:1.85rem;letter-spacing:-0.02em;">
        {{ $branding->schoolDistrictTerm() }} task checklist
    </h1>
    <p style="color:#5a6577;line-height:1.55;max-width:40rem;">
        Sign in with your Microsoft 365 account. Authorization comes from {{ $branding->applicationName() }}
        roles and school assignments — not Entra groups. District Manager and District Admin are managed in-app.
    </p>

    @auth
        <p>You are signed in as <strong>{{ auth()->user()->email }}</strong>.</p>
        @if (filled(auth()->user()->title))
            <p>Title: <strong>{{ auth()->user()->title }}</strong></p>
        @endif
        @if (auth()->user()->is_district_admin)
            <p style="color:#0b5f8a;font-weight:600;">District Admin privileges are active.</p>
        @endif
        @if (auth()->user()->is_district_manager)
            <p style="color:#0b5f8a;font-weight:600;">District Manager privileges are active.</p>
        @elseif (auth()->user()->is_district_view)
            <p style="color:#0b5f8a;font-weight:600;">District View is active (read-only).</p>
        @endif
        <p style="margin-top:1.25rem;display:flex;gap:0.75rem;flex-wrap:wrap;">
            <a class="dc-btn" href="{{ route('articles.index') }}">Articles</a>
            <a class="dc-btn secondary" href="{{ route('school.my-tasks') }}">My tasks</a>
            <a class="dc-btn secondary" href="{{ route('school.status') }}">School status</a>
            @if (auth()->user()->canViewDistrictAdmin())
                <a class="dc-btn secondary" href="{{ route('admin.dashboard') }}">Admin dashboard</a>
            @endif
        </p>
    @else
        <p>
            <a class="dc-btn" href="{{ route('auth.entra.redirect') }}">Sign in with Microsoft</a>
        </p>
    @endauth

    <section style="margin-top:2.5rem;padding-top:1.5rem;border-top:1px solid #d5dde6;">
        <h2 style="font-size:1.1rem;">SharePoint smart object (Option B)</h2>
        <p style="color:#5a6577;">
            SPFx web parts should call <code>GET /api/me/tasks</code> with an Entra Bearer token.
            The API returns the caller’s assigned open tasks using the same rules as My tasks.
        </p>
    </section>
@endsection
