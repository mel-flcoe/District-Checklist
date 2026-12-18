@extends('layouts.app')

@section('title', ($mode === 'create' ? 'Add task' : 'Edit task').' — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">
        {{ $mode === 'create' ? 'Add district task' : 'Edit task' }}
    </h1>
    <p class="muted">Anchor due date must be in the future on create. Monthly/yearly recurrence uses a fixed calendar.</p>

    @if ($mode === 'create')
        <section style="margin:0 0 1.5rem;padding:1rem;border:1px solid var(--dc-border);border-radius:8px;background:rgba(255,255,255,0.7);max-width:40rem;">
            <h2 style="font-size:1.05rem;margin:0 0 0.35rem;">Import district tasks from CSV</h2>
            <p class="muted" style="margin-top:0;">
                Required headers: title, target_role, completion_mode, school_target_mode, anchor_due_date, recurrence.
                Optional weblinks: weblink1_name, weblink1_url, weblink2_name, weblink2_url (https:// only).
                Valid rows are added; bad rows are skipped and listed on the import page.
                <a class="dc-link" href="{{ route('admin.import.template', 'tasks') }}">Download district tasks template</a>
            </p>
            <form class="dc-form" method="post" action="{{ route('admin.import.store') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="kind" value="tasks">
                <label for="task_csv_file">CSV file</label>
                <input id="task_csv_file" name="csv_file" type="file" accept=".csv,text/csv,text/plain" required @disabled(! $canEditAdmin)>
                <div class="actions">
                    @if ($canEditAdmin)
                        <button class="dc-btn" type="submit">Import district tasks</button>
                    @endif
                    <a class="dc-btn secondary" href="{{ route('admin.import.index') }}">Open Import/Export</a>
                </div>
            </form>
        </section>
    @endif

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form
        class="dc-form"
        method="post"
        action="{{ $mode === 'create' ? route('admin.tasks.store') : route('admin.tasks.update', $definition) }}"
    >
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif

        <label for="title">Title</label>
        <input id="title" name="title" type="text" maxlength="200" value="{{ old('title', $definition->title) }}" required @disabled(! $canEditAdmin)>

        <label for="description">Description (HTML)</label>
        <textarea id="description" name="description" rows="6" @disabled(! $canEditAdmin)>{{ old('description', $definition->description) }}</textarea>
        <p class="muted" style="margin-top:0.35rem;">Rich text is sanitized on save (same allowlist as the digest intro).</p>

        @include('partials.task-weblink-fields', [
            'definition' => $definition,
            'editable' => $canEditAdmin,
        ])

        <label for="target_role_id">Target role</label>
        <select id="target_role_id" name="target_role_id" required @disabled(! $canEditAdmin)>
            @foreach ($roles as $role)
                <option value="{{ $role->id }}" @selected((int) old('target_role_id', $definition->target_role_id) === (int) $role->id)>
                    {{ $role->name }} ({{ $role->scope }})
                </option>
            @endforeach
        </select>

        <label for="completion_mode">Completion mode</label>
        <select id="completion_mode" name="completion_mode" required @disabled(! $canEditAdmin)>
            <option value="school" @selected(old('completion_mode', $definition->completion_mode) === 'school')>School</option>
            <option value="individual" @selected(old('completion_mode', $definition->completion_mode) === 'individual')>Individual</option>
        </select>

        @include('admin.partials.managed-school-toggle', [
            'indexRoute' => $mode === 'create' ? 'admin.tasks.create' : 'admin.tasks.edit',
            'managedOnly' => $managedOnly ?? false,
            'canFilterManagedSchools' => $canFilterManagedSchools ?? false,
            'toggleParams' => $mode === 'edit' ? ['task' => $definition] : [],
            'clientFilter' => true,
        ])

        @php($targetMode = old('school_target_mode', $definition->school_target_mode))
        <label for="school_target_mode">School targeting</label>
        <select id="school_target_mode" name="school_target_mode" required @disabled(! $canEditAdmin)>
            <option value="all_schools" @selected($targetMode === 'all_schools')>All active schools</option>
            <option value="selected_schools" @selected($targetMode === 'selected_schools')>Selected schools</option>
        </select>

        <fieldset
            id="school-picker"
            data-school-picker
            style="border:none;padding:0;margin:0.75rem 0 0;{{ $targetMode === 'all_schools' ? 'display:none;' : '' }}"
            @if ($targetMode === 'all_schools') hidden @endif
        >
            <legend style="font-weight:600;margin-bottom:0.25rem;text-align:left;">Schools</legend>
            <div class="school-checks">
                @foreach ($schools as $school)
                    <div class="check-row" data-school-managed="{{ in_array((int) $school->id, $managedSchoolIds ?? [], true) ? '1' : '0' }}">
                        <input
                            id="school_{{ $school->id }}"
                            name="school_ids[]"
                            type="checkbox"
                            value="{{ $school->id }}"
                            @checked(in_array((int) $school->id, array_map('intval', old('school_ids', $selectedSchoolIds)), true))
                            @disabled($targetMode === 'all_schools' || ! $canEditAdmin)
                        >
                        <label for="school_{{ $school->id }}">{{ $school->name }}</label>
                    </div>
                @endforeach
            </div>
        </fieldset>

        <label for="anchor_due_date">Anchor due date</label>
        <input
            id="anchor_due_date"
            name="anchor_due_date"
            type="date"
            value="{{ old('anchor_due_date', optional($definition->anchor_due_date)->toDateString()) }}"
            required
            @disabled(! $canEditAdmin)
        >

        <label for="recurrence">Recurrence</label>
        <select id="recurrence" name="recurrence" required @disabled(! $canEditAdmin)>
            <option value="none" @selected(old('recurrence', $definition->recurrence ?? 'none') === 'none')>None</option>
            <option value="monthly" @selected(old('recurrence', $definition->recurrence) === 'monthly')>Monthly</option>
            <option value="yearly" @selected(old('recurrence', $definition->recurrence) === 'yearly')>Yearly</option>
        </select>

        @php($recurrenceValue = old('recurrence', $definition->recurrence ?? 'none'))
        <label for="recurrence_end_date" @if ($recurrenceValue === 'none') hidden style="display:none;" @endif>Recurrence end (optional)</label>
        <input
            id="recurrence_end_date"
            name="recurrence_end_date"
            type="date"
            value="{{ old('recurrence_end_date', optional($definition->recurrence_end_date)->toDateString()) }}"
            @disabled(! $canEditAdmin)
            @if ($recurrenceValue === 'none') hidden style="display:none;" @endif
        >

        <label for="horizon_months">Materialize horizon (months)</label>
        <input id="horizon_months" name="horizon_months" type="number" min="1" max="60" value="{{ old('horizon_months', $definition->horizon_months ?? 12) }}" @disabled(! $canEditAdmin)>

        @include('admin.partials.toggle', [
            'id' => 'is_active',
            'name' => 'is_active',
            'label' => 'Active',
            'checked' => old('is_active', $definition->is_active ?? true),
            'disabled' => ! $canEditAdmin,
        ])

        <div class="actions">
            @if ($canEditAdmin)
                <button class="dc-btn" type="submit">Save</button>
            @endif
            <a class="dc-btn secondary" href="{{ route('admin.tasks.index') }}">Cancel</a>
        </div>
    </form>

    <script>
        (function () {
            const mode = document.getElementById('school_target_mode');
            const picker = document.getElementById('school-picker');
            if (!mode || !picker) {
                return;
            }

            const syncPicker = function () {
                const selected = mode.value === 'selected_schools';
                picker.hidden = !selected;
                picker.style.display = selected ? '' : 'none';
                picker.querySelectorAll('input[type="checkbox"]').forEach(function (input) {
                    input.disabled = !selected;
                });
            };

            mode.addEventListener('change', syncPicker);
            syncPicker();
        })();
    </script>

    @include('partials.task-recurrence-horizon-script')

    @include('partials.html-editor', [
        'selector' => '#description',
        'enabled' => $canEditAdmin,
        'height' => 200,
    ])
@endsection
