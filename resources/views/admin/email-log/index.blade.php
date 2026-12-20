@extends('layouts.app')

@section('title', 'Email log — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">Email log</h1>
    <p class="muted" style="max-width:42rem;line-height:1.5;">
        Digest outcomes for each user considered on a run: sent, failed, or skipped, with the reason.
        One-off District Admin notifications are listed too. The once-per-day send guard is unchanged.
    </p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form class="dc-form" method="get" action="{{ route('admin.email-log.index') }}">
        <label for="user_id">User</label>
        <select id="user_id" name="user_id">
            <option value="">All users</option>
            @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected((int) ($filters['user_id'] ?? 0) === (int) $user->id)>
                    {{ $user->first_name }} {{ $user->last_name }} ({{ $user->email }})
                </option>
            @endforeach
        </select>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%, 12rem), 1fr));gap:1rem;max-width:40rem;">
            <div>
                <label for="date_from">Date from</label>
                <input id="date_from" name="date_from" type="date" value="{{ $filters['date_from'] }}">
            </div>
            <div>
                <label for="date_to">Date to</label>
                <input id="date_to" name="date_to" type="date" value="{{ $filters['date_to'] }}">
            </div>
        </div>

        <label for="outcome">Outcome</label>
        <select id="outcome" name="outcome">
            <option value="">All outcomes</option>
            <option value="sent" @selected(($filters['outcome'] ?? '') === 'sent')>Sent</option>
            <option value="failed" @selected(($filters['outcome'] ?? '') === 'failed')>Failed</option>
            <option value="skipped" @selected(($filters['outcome'] ?? '') === 'skipped')>Skipped</option>
        </select>

        <div class="actions">
            <button class="dc-btn" type="submit">Filter</button>
            <a class="dc-btn secondary" href="{{ route('admin.email-log.export', request()->query()) }}">Export CSV</a>
        </div>
    </form>

    <div class="dc-table-wrap" role="region" aria-label="Email log" tabindex="0">
        <table class="dc-table dc-table--stack">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Recipient</th>
                    <th>Digest date</th>
                    <th>Time</th>
                    <th>Outcome</th>
                    <th>Reason</th>
                    <th>Subject</th>
                    <th>Lines</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td data-label="User">{{ $query->userLabel($log->user) }}</td>
                        <td data-label="Recipient">{{ $log->recipient_email }}</td>
                        <td data-label="Digest date">{{ \App\Support\DateDisplay::format($log->digest_date) }}</td>
                        <td data-label="Time">{{ $query->formatDateTime($log->occurred_at) }}</td>
                        <td data-label="Outcome">{{ ucfirst($log->outcome) }}</td>
                        <td data-label="Reason">{{ $log->reason ?: '—' }}</td>
                        <td data-label="Subject">{{ $log->subject ?: '—' }}</td>
                        <td data-label="Lines">{{ $log->task_line_count ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="muted">No email log rows match this filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
