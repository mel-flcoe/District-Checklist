@extends('layouts.app')

@section('title', 'Confirm notification — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">Confirm notification</h1>
        <a class="dc-btn secondary" href="{{ route('admin.notifications.create') }}">Edit</a>
    </div>
    <p class="muted">Check the recipient, subject, and message, then confirm to send.</p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <dl class="dc-detail">
        <div><dt>To</dt><dd>{{ $recipient->first_name }} {{ $recipient->last_name }} ({{ $recipient->email }})</dd></div>
        <div><dt>Subject</dt><dd>{{ $subject }}</dd></div>
        <div>
            <dt>Message</dt>
            <dd style="white-space:pre-wrap;overflow-wrap:anywhere;">{{ $message }}</dd>
        </div>
    </dl>

    <form
        class="dc-form"
        method="post"
        action="{{ route('admin.notifications.send') }}"
        onsubmit="return confirm(@js('Send this email to '.$recipient->email.'?'))"
    >
        @csrf
        <input type="hidden" name="confirmed" value="1">

        <div class="actions">
            <button class="dc-btn" type="submit">Confirm send</button>
            <a class="dc-btn secondary" href="{{ route('admin.notifications.create') }}">Edit</a>
        </div>
    </form>
@endsection
