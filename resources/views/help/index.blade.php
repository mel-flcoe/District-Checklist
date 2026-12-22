@extends('layouts.app')

@section('title', 'Help — '.$branding->applicationName())

@section('content')
    @include('help.partials.nav')

    <article class="dc-help">
        <h1>Help</h1>
        <p>These guides explain how District Checklist works. Open the guide that matches your work. You can also open the other guides.</p>

        <ul class="dc-help-guides">
            <li>
                <a class="dc-link" href="{{ route('help.school-staff') }}">School staff</a>
                <span class="muted"> — sign in, My tasks, complete and reopen work, and the daily email.</span>
                @if ($primaryGuide === 'school-staff')
                    <strong> Start here.</strong>
                @endif
            </li>
            <li>
                <a class="dc-link" href="{{ route('help.school-managers') }}">School managers</a>
                <span class="muted"> — review the schools you manage, print open work, and past-due email copies.</span>
                @if ($managesSchools)
                    <strong> You manage at least one school.</strong>
                @endif
            </li>
            <li>
                <a class="dc-link" href="{{ route('help.district') }}">District users</a>
                <span class="muted"> — the dashboard, admin screens, and what District View, District Manager, and District Admin can do.</span>
                @if ($primaryGuide === 'district')
                    <strong> Start here.</strong>
                @endif
            </li>
        </ul>
    </article>
@endsection
