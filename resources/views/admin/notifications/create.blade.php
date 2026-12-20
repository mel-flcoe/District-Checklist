@extends('layouts.app')

@section('title', 'Send notification — Admin')

@section('content')
    @include('admin.partials.nav')

    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
        <h1 style="margin:0;font-size:1.75rem;letter-spacing:-0.02em;">Send notification</h1>
        <a class="dc-btn secondary" href="{{ route('admin.users.index') }}">Back to users</a>
    </div>
    <p class="muted">Send one email to one active user. Review the message before it goes out.</p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form class="dc-form" method="post" action="{{ route('admin.notifications.review') }}">
        @csrf

        <label for="user_id">User</label>
        <select id="user_id" name="user_id" required>
            <option value="">Choose an active user</option>
            @foreach ($recipients as $recipient)
                <option value="{{ $recipient->id }}" @selected((int) $selectedUserId === (int) $recipient->id)>
                    {{ $recipient->last_name }}, {{ $recipient->first_name }} ({{ $recipient->email }})
                </option>
            @endforeach
        </select>

        <label for="subject">Subject</label>
        <input id="subject" name="subject" type="text" maxlength="200" value="{{ $subject }}" required>

        <label for="message">Message</label>
        <textarea id="message" name="message" rows="8" maxlength="10000" required>{{ $message }}</textarea>
        <p class="muted" style="margin-top:0.35rem;">Links in the message are sent as https.</p>

        <div class="actions">
            <button class="dc-btn" type="submit">Review</button>
            <a class="dc-btn secondary" href="{{ route('admin.users.index') }}">Cancel</a>
        </div>
    </form>
@endsection
