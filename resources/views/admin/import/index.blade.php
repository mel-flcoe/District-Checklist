@extends('layouts.app')

@section('title', 'CSV import — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">CSV import</h1>
    <p class="muted" style="max-width:42rem;line-height:1.5;">
        District Admins can upload schools, users, district tasks, or role assignments from a CSV.
        Valid rows are saved; invalid rows are skipped and listed below.
        Users are matched by email. Do not include Entra object IDs.
        District Admin is an app-managed flag.
    </p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form class="dc-form" method="post" action="{{ route('admin.import.store') }}" enctype="multipart/form-data">
        @csrf

        <label for="kind">Import type</label>
        <select id="kind" name="kind" required @disabled(! $canEditAdmin)>
            @foreach ($catalog as $kind => $spec)
                <option value="{{ $kind }}" @selected(old('kind', $result['kind'] ?? 'schools') === $kind)>
                    {{ $spec['label'] }}
                </option>
            @endforeach
        </select>

        <label for="csv_file">CSV file</label>
        <input id="csv_file" name="csv_file" type="file" accept=".csv,text/csv,text/plain" required @disabled(! $canEditAdmin)>

        <div class="actions">
            @if ($canEditAdmin)
                <button class="dc-btn" type="submit">Import CSV</button>
            @endif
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
            <table class="dc-table" style="margin-top:0.75rem;">
                <thead>
                    <tr>
                        <th>Row</th>
                        <th>Error</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($result['errors'] as $error)
                        <tr>
                            <td>{{ $error['row'] }}</td>
                            <td>{{ $error['message'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="muted">No row errors.</p>
        @endif
    @endif
@endsection
