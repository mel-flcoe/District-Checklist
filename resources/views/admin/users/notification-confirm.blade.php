@extends('layouts.app')

@section('title', 'Send notification — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">Send notification</h1>
        <a class="dc-btn secondary" href="{{ route('admin.users.show', $user) }}">Back to user</a>
    </div>
    <p class="muted" style="max-width:40rem;line-height:1.5;">
        Send {{ $user->first_name }} {{ $user->last_name }} the daily notification for today.
    </p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <dl class="dc-detail">
        <div><dt>To</dt><dd>{{ $user->first_name }} {{ $user->last_name }} ({{ $user->email }})</dd></div>
    </dl>

    @if (! $hasDigestLines)
        <p class="muted">This user has no qualifying daily notification lines, so no email will be sent.</p>
        <div class="actions" style="display:flex;gap:0.75rem;flex-wrap:wrap;">
            <a class="dc-btn secondary" href="{{ route('admin.users.show', $user) }}">Back to user</a>
        </div>
    @else
        <form
            class="dc-form"
            method="post"
            action="{{ route('admin.users.notification.send', $user) }}"
            onsubmit="return confirm(@js('Send this user the daily notification?'))"
        >
            @csrf
            <input type="hidden" name="confirmed" value="1">

            <div class="actions">
                <button class="dc-btn" type="submit">Confirm send</button>
                <a class="dc-btn secondary" href="{{ route('admin.users.show', $user) }}">Cancel</a>
            </div>
        </form>
    @endif
@endsection
