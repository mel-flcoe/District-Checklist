@extends('layouts.app')

@section('title', 'Import/Export — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">Import/Export</h1>
    <p class="muted" style="max-width:42rem;line-height:1.5;">
        District Managers can upload schools, users, district tasks, or role assignments from a CSV,
        and export district task definitions by Anchor Due Date range.
        Valid import rows are saved; invalid rows are skipped and listed below.
        Users are matched by email. Do not include Entra object IDs.
        District Manager is an app-managed flag. Elevated District Admin is not included on user CSV import.
    </p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @if (session('status'))
        <p class="flash" role="status">{{ session('status') }}</p>
    @endif

    <section style="margin:0 0 2rem;padding:1rem;border:1px solid var(--dc-border);border-radius:8px;background:rgba(255,255,255,0.7);max-width:40rem;">
        <h2 style="font-size:1.15rem;margin:0 0 0.5rem;">Export district task definitions</h2>
        <p class="muted" style="margin-top:0;line-height:1.5;">
            Download task definitions whose Anchor Due Date falls in the range (inclusive).
            Columns match the district tasks import template.
        </p>
        <form class="dc-form" method="get" action="{{ route('admin.import.export') }}">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;max-width:28rem;">
                <div>
                    <label for="anchor_due_from">Anchor Due Date from</label>
                    <input id="anchor_due_from" name="anchor_due_from" type="date" value="{{ old('anchor_due_from', request('anchor_due_from')) }}" required>
                </div>
                <div>
                    <label for="anchor_due_to">Anchor Due Date to</label>
                    <input id="anchor_due_to" name="anchor_due_to" type="date" value="{{ old('anchor_due_to', request('anchor_due_to')) }}" required>
                </div>
            </div>
            <div class="actions">
                <button class="dc-btn" type="submit">Export CSV</button>
            </div>
        </form>
    </section>

    <h2 style="font-size:1.15rem;margin:0 0 0.5rem;">Import CSV</h2>
    <form class="dc-form" method="post" action="{{ route('admin.import.store') }}" enctype="multipart/form-data">
        @csrf

        <label for="kind">Import type</label>
        <select id="kind" name="kind" required>
            @foreach ($catalog as $kind => $spec)
                <option value="{{ $kind }}" @selected(old('kind', $result['kind'] ?? 'schools') === $kind)>
                    {{ $spec['label'] }}
                </option>
            @endforeach
        </select>

        <label for="csv_file">CSV file</label>
        <input id="csv_file" name="csv_file" type="file" accept=".csv,text/csv,text/plain" required>

        <div class="actions">
            <button class="dc-btn" type="submit">Import CSV</button>
            <a class="dc-btn secondary" href="{{ route('admin.dashboard') }}">Cancel</a>
        </div>
    </form>

    <h2 style="font-size:1.15rem;margin:2rem 0 0.5rem;">Column headers</h2>
    <p class="muted">Header names are case-insensitive. Extra columns are ignored unless they are Entra identifiers.</p>

    @foreach ($catalog as $kind => $spec)
        <section style="margin-top:1.25rem;">
            <h3 style="font-size:1.05rem;margin:0 0 0.35rem;">{{ $spec['label'] }}</h3>
            <p class="muted" style="margin-top:0;">{{ $spec['note'] }}</p>
            <p>
                <strong>Headers:</strong>
                <code>{{ implode(', ', array_merge($spec['required'], $spec['optional'])) }}</code>
            </p>
            <p>
                <strong>Required:</strong>
                <code>{{ implode(', ', $spec['required']) }}</code>
            </p>
            <p>
                <strong>Optional:</strong>
                <code>{{ implode(', ', $spec['optional']) }}</code>
            </p>
            <p>
                <a class="dc-link" href="{{ route('admin.import.template', $kind) }}">Download {{ strtolower($spec['label']) }} template</a>
            </p>
        </section>
    @endforeach

    @if (is_array($result))
        <h2 style="font-size:1.15rem;margin:2rem 0 0.5rem;">Last import</h2>
        <p class="muted">
            {{ $result['created'] }} created ·
            {{ $result['updated'] }} updated ·
            {{ $result['skipped'] }} skipped
        </p>

        @if (! empty($result['errors']))
            <div class="dc-table-wrap">
                <table class="dc-table dc-table--stack">
                    <thead>
                        <tr>
                            <th>Row</th>
                            <th>Error</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($result['errors'] as $error)
                            <tr>
                                <td data-label="Row">{{ $error['row'] }}</td>
                                <td data-label="Error">{{ $error['message'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="muted">No row errors.</p>
        @endif
    @endif
@endsection
