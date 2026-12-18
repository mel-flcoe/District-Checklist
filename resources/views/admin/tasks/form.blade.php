@extends('layouts.app')

@section('title', ($mode === 'create' ? 'Add task' : 'Edit task').' — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">
        {{ $mode === 'create' ? 'Add district task' : 'Edit task' }}
    </h1>
    <p class="muted">Anchor due date must be in the future on create. Monthly/yearly recurrence uses a fixed calendar.</p>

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
            @if ($mode === 'edit' && $canEditAdmin)
                <button class="dc-btn secondary" type="button" id="dc-clear-instances-open">
                    Delete / clear instances
                </button>
            @endif
        </div>
    </form>

    @if ($mode === 'edit' && $canEditAdmin)
        <dialog id="dc-clear-instances-dialog" class="dc-dialog">
            <form class="dc-form" method="post" action="{{ route('admin.tasks.instances.clear', $definition) }}" id="dc-clear-instances-form">
                @csrf
                <h2 style="margin:0 0 0.5rem;font-size:1.25rem;">Clear task instances</h2>
                <p class="muted" style="margin:0 0 1rem;">
                    Clears instances of <strong>{{ $definition->title }}</strong>
                    ({{ ($instanceCounts['open'] ?? 0) }} open,
                    {{ ($instanceCounts['completed'] ?? 0) }} completed).
                    Does not delete the task definition.
                </p>

                <div data-clear-step="1">
                    <label for="school_scope">Schools</label>
                    <select id="school_scope" name="school_scope" required>
                        <option value="all" @selected(old('school_scope', 'all') === 'all')>All schools</option>
                        <option value="selected" @selected(old('school_scope') === 'selected')>Selected schools</option>
                    </select>

                    <fieldset
                        id="clear-school-picker"
                        style="border:none;padding:0;margin:0.75rem 0 0;"
                        @if (old('school_scope', 'all') !== 'selected') hidden @endif
                    >
                        <legend style="font-weight:600;margin-bottom:0.25rem;text-align:left;">Schools with instances</legend>
                        <div class="school-checks">
                            @forelse (($instanceSchools ?? collect()) as $school)
                                <div class="check-row">
                                    <input
                                        id="clear_school_{{ $school->id }}"
                                        name="school_ids[]"
                                        type="checkbox"
                                        value="{{ $school->id }}"
                                        @checked(in_array((int) $school->id, array_map('intval', old('school_ids', [])), true))
                                    >
                                    <label for="clear_school_{{ $school->id }}">{{ $school->name }}</label>
                                </div>
                            @empty
                                <p class="muted">No school instances yet.</p>
                            @endforelse
                        </div>
                    </fieldset>

                    <label for="instance_status_scope" style="margin-top:0.75rem;">Instance status</label>
                    <select id="instance_status_scope" name="instance_status_scope" required>
                        <option value="open" @selected(old('instance_status_scope') === 'open')>Open only</option>
                        <option value="completed" @selected(old('instance_status_scope') === 'completed')>Completed only</option>
                        <option value="both" @selected(old('instance_status_scope', 'both') === 'both')>Open and completed</option>
                    </select>

                    <label for="delete_mode" style="margin-top:0.75rem;">Delete mode</label>
                    <select id="delete_mode" name="delete_mode" required>
                        <option value="soft" @selected(old('delete_mode', 'soft') === 'soft')>Soft delete (cancel; keep audit trail)</option>
                        <option value="hard" @selected(old('delete_mode') === 'hard')>Hard delete (remove rows)</option>
                    </select>

                    <div class="actions" style="margin-top:1rem;">
                        <button class="dc-btn" type="button" id="dc-clear-instances-next">Continue</button>
                        <button class="dc-btn secondary" type="button" data-clear-close>Cancel</button>
                    </div>
                </div>

                <div data-clear-step="2" hidden>
                    <p id="dc-clear-summary" style="margin:0 0 0.75rem;line-height:1.5;"></p>
                    <label for="confirm_title">Type the task title to confirm</label>
                    <input id="confirm_title" name="confirm_title" type="text" value="{{ old('confirm_title') }}" autocomplete="off" required>
                    <input type="hidden" name="confirmed" value="1">
                    <div class="actions" style="margin-top:1rem;">
                        <button class="dc-btn" type="submit">Confirm clear</button>
                        <button class="dc-btn secondary" type="button" id="dc-clear-instances-back">Back</button>
                        <button class="dc-btn secondary" type="button" data-clear-close>Cancel</button>
                    </div>
                </div>
            </form>
        </dialog>

        @push('head')
            <style>
                .dc-dialog {
                    border: 1px solid var(--dc-border);
                    border-radius: 10px;
                    padding: 1.1rem 1.25rem 1.25rem;
                    max-width: min(32rem, calc(100vw - 2rem));
                    width: 100%;
                    background: #fff;
                    color: inherit;
                }
                .dc-dialog::backdrop {
                    background: rgba(15, 23, 42, 0.45);
                }
            </style>
        @endpush
    @endif

    <script>
        (function () {
            const mode = document.getElementById('school_target_mode');
            const picker = document.getElementById('school-picker');
            if (mode && picker) {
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
            }

            const dialog = document.getElementById('dc-clear-instances-dialog');
            if (!dialog) {
                return;
            }

            const openBtn = document.getElementById('dc-clear-instances-open');
            const schoolScope = document.getElementById('school_scope');
            const clearPicker = document.getElementById('clear-school-picker');
            const step1 = dialog.querySelector('[data-clear-step="1"]');
            const step2 = dialog.querySelector('[data-clear-step="2"]');
            const summary = document.getElementById('dc-clear-summary');
            const taskTitle = @js($definition->title);

            const showStep = function (step) {
                step1.hidden = step !== 1;
                step2.hidden = step !== 2;
            };

            const syncClearSchools = function () {
                const selected = schoolScope.value === 'selected';
                clearPicker.hidden = !selected;
            };

            schoolScope.addEventListener('change', syncClearSchools);
            syncClearSchools();

            openBtn?.addEventListener('click', function () {
                showStep(1);
                dialog.showModal();
            });

            dialog.querySelectorAll('[data-clear-close]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    dialog.close();
                });
            });

            document.getElementById('dc-clear-instances-back')?.addEventListener('click', function () {
                showStep(1);
            });

            document.getElementById('dc-clear-instances-next')?.addEventListener('click', function () {
                if (schoolScope.value === 'selected') {
                    const checked = clearPicker.querySelectorAll('input[type="checkbox"]:checked');
                    if (!checked.length) {
                        alert('Select at least one school.');
                        return;
                    }
                }

                const statusLabel = {
                    open: 'open instances only',
                    completed: 'completed instances only',
                    both: 'open and completed instances',
                }[document.getElementById('instance_status_scope').value] || 'matching instances';

                const modeLabel = document.getElementById('delete_mode').value === 'hard'
                    ? 'Hard delete (rows removed)'
                    : 'Soft delete (cancelled; audit trail kept)';

                const schoolLabel = schoolScope.value === 'all'
                    ? 'all schools'
                    : (clearPicker.querySelectorAll('input[type="checkbox"]:checked').length + ' selected school(s)');

                summary.innerHTML = 'You are about to clear <strong>' + statusLabel + '</strong> for <strong>'
                    + schoolLabel + '</strong> on task <strong>' + taskTitle + '</strong>.<br><br>'
                    + modeLabel + '.';
                showStep(2);
            });

            @if ($errors->has('confirm_title') || $errors->has('school_ids') || $errors->has('delete_mode'))
                showStep(2);
                dialog.showModal();
            @endif
        })();
    </script>

    @include('partials.task-recurrence-horizon-script')

    @include('partials.html-editor', [
        'selector' => '#description',
        'enabled' => $canEditAdmin,
        'height' => 200,
    ])
@endsection
