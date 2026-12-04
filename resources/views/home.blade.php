@extends('layouts.app')

@section('title', $branding->organizationName())

@section('content')
    <h1 style="margin-top:0;font-size:1.85rem;letter-spacing:-0.02em;">
        School district task checklist
    </h1>
    <p style="color:#5a6577;line-height:1.55;max-width:40rem;">
        Sign in with your Microsoft 365 account. Authorization comes from District Checklist
        roles and school assignments — not Entra groups. District Admin is managed in-app.
    </p>

    @auth
        <p>You are signed in as <strong>{{ auth()->user()->email }}</strong>.</p>
        @if (auth()->user()->is_district_admin)
            <p style="color:#0b5f8a;font-weight:600;">District Admin privileges are active.</p>
        @endif
    @else
        <p>
            <a class="dc-btn" href="{{ route('auth.entra.redirect') }}">Sign in with Microsoft</a>
        </p>
    @endauth

    <section style="margin-top:2.5rem;padding-top:1.5rem;border-top:1px solid #d5dde6;">
        <h2 style="font-size:1.1rem;">SharePoint smart object (Option B)</h2>
        <p style="color:#5a6577;">
            SPFx web parts should call <code>GET /api/me/tasks</code> with an Entra Bearer token.
            See the README for JWT validation policy notes.
        </p>
    </section>
@endsection
