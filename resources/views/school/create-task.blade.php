@extends('layouts.app')

@section('title', 'Create school task — '.$branding->organizationName())

@section('content')
    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">Create school task</h1>
    <p class="muted" style="max-width:40rem;line-height:1.5;">
        School-origin tasks apply to your selected school. You cannot edit or delete district-origin checklist items.
    </p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @php($canCreateSchoolTask = ! ($capabilities['is_district_view'] ?? false))
    <form class="dc-form" method="post" action="{{ route('school.tasks.store') }}">
        @csrf

        <label for="title">Title</label>
        <input id="title" name="title" type="text" maxlength="200" value="{{ old('title') }}" required @disabled(! $canCreateSchoolTask)>

        <label for="description">Description (HTML)</label>
        <textarea id="description" name="description" rows="6" @disabled(! $canCreateSchoolTask)>{{ old('description') }}</textarea>
        <p class="muted" style="margin-top:0.35rem;">Rich text is sanitized on save (same allowlist as the digest intro).</p>

        @include('partials.task-weblink-fields', [
            'definition' => null,
            'editable' => $canCreateSchoolTask,
        ])

        @include('admin.partials.managed-school-toggle', [
            'indexRoute' => 'school.tasks.create',
            'managedOnly' => $managedOnly ?? false,
            'canFilterManagedSchools' => $canFilterManagedSchools ?? false,
            'clientFilter' => true,
        ])

        <label for="created_at_school_id">School</label>
        <select id="created_at_school_id" name="created_at_school_id" required @disabled(! $canCreateSchoolTask)>
            @foreach ($schools as $school)
                <option value="{{ $school->id }}" data-school-managed="{{ in_array((int) $school->id, $managedSchoolIds ?? [], true) ? '1' : '0' }}" @selected((int) old('created_at_school_id') === (int) $school->id)>
                    {{ $school->name }}
                </option>
            @endforeach
        </select>

        <label for="target_role_id">Target role</label>
        <select id="target_role_id" name="target_role_id" required @disabled(! $canCreateSchoolTask)>
            @foreach ($roles as $role)
                <option value="{{ $role->id }}" @selected((int) old('target_role_id') === (int) $role->id)>
                    {{ $role->name }} ({{ $role->scope }})
                </option>
            @endforeach
        </select>

        <label for="completion_mode">Completion mode</label>
        <select id="completion_mode" name="completion_mode" required @disabled(! $canCreateSchoolTask)>
            <option value="school" @selected(old('completion_mode', 'school') === 'school')>School — one completion clears for the school</option>
            <option value="individual" @selected(old('completion_mode') === 'individual')>Individual — each assignee must complete</option>
        </select>

        <label for="anchor_due_date">Due date (must be future)</label>
        <input id="anchor_due_date" name="anchor_due_date" type="date" value="{{ old('anchor_due_date') }}" required @disabled(! $canCreateSchoolTask)>

        <label for="recurrence">Recurrence (fixed calendar)</label>
        <select id="recurrence" name="recurrence" required @disabled(! $canCreateSchoolTask)>
            <option value="none" @selected(old('recurrence', 'none') === 'none')>None</option>
            <option value="monthly" @selected(old('recurrence') === 'monthly')>Monthly</option>
            <option value="yearly" @selected(old('recurrence') === 'yearly')>Yearly</option>
        </select>

        @php($recurrenceValue = old('recurrence', 'none'))
        <label for="recurrence_end_date" @if ($recurrenceValue === 'none') hidden style="display:none;" @endif>Recurrence end (optional)</label>
        <input
            id="recurrence_end_date"
            name="recurrence_end_date"
            type="date"
            value="{{ old('recurrence_end_date') }}"
            @disabled(! $canCreateSchoolTask)
            @if ($recurrenceValue === 'none') hidden style="display:none;" @endif
        >

        <label for="horizon_months">Materialize horizon (months)</label>
        <input id="horizon_months" name="horizon_months" type="number" min="1" max="60" value="{{ old('horizon_months', 12) }}" @disabled(! $canCreateSchoolTask)>

        <div class="actions">
            @if ($canCreateSchoolTask)
                <button class="dc-btn" type="submit">Create task</button>
            @endif
            <a class="dc-btn secondary" href="{{ route('school.my-tasks') }}">Cancel</a>
        </div>
    </form>

    @include('partials.task-recurrence-horizon-script')

    @include('partials.html-editor', [
        'selector' => '#description',
        'enabled' => $canCreateSchoolTask,
        'height' => 200,
    ])
@endsection
