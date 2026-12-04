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
        <input id="title" name="title" type="text" maxlength="200" value="{{ old('title', $definition->title) }}" required>

        <label for="description">Description</label>
        <textarea id="description" name="description" rows="3">{{ old('description', $definition->description) }}</textarea>

        <label for="target_role_id">Target role</label>
        <select id="target_role_id" name="target_role_id" required>
            @foreach ($roles as $role)
                <option value="{{ $role->id }}" @selected((int) old('target_role_id', $definition->target_role_id) === (int) $role->id)>
                    {{ $role->name }} ({{ $role->scope }})
                </option>
            @endforeach
        </select>

        <label for="completion_mode">Completion mode</label>
        <select id="completion_mode" name="completion_mode" required>
            <option value="school" @selected(old('completion_mode', $definition->completion_mode) === 'school')>School</option>
            <option value="individual" @selected(old('completion_mode', $definition->completion_mode) === 'individual')>Individual</option>
        </select>

        <label for="school_target_mode">School targeting</label>
        <select id="school_target_mode" name="school_target_mode" required>
            <option value="all_schools" @selected(old('school_target_mode', $definition->school_target_mode) === 'all_schools')>All active schools</option>
            <option value="selected_schools" @selected(old('school_target_mode', $definition->school_target_mode) === 'selected_schools')>Selected schools</option>
        </select>

        <fieldset style="border:none;padding:0;margin:0.75rem 0 0;">
            <legend style="font-weight:600;margin-bottom:0.35rem;">Schools (when selected)</legend>
            <div class="school-checks">
                @foreach ($schools as $school)
                    <div class="check-row">
                        <input
                            id="school_{{ $school->id }}"
                            name="school_ids[]"
                            type="checkbox"
                            value="{{ $school->id }}"
                            @checked(in_array((int) $school->id, array_map('intval', old('school_ids', $selectedSchoolIds)), true))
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
        >

        <label for="recurrence">Recurrence</label>
        <select id="recurrence" name="recurrence" required>
            <option value="none" @selected(old('recurrence', $definition->recurrence ?? 'none') === 'none')>None</option>
            <option value="monthly" @selected(old('recurrence', $definition->recurrence) === 'monthly')>Monthly</option>
            <option value="yearly" @selected(old('recurrence', $definition->recurrence) === 'yearly')>Yearly</option>
        </select>

        <label for="recurrence_end_date">Recurrence end (optional)</label>
        <input
            id="recurrence_end_date"
            name="recurrence_end_date"
            type="date"
            value="{{ old('recurrence_end_date', optional($definition->recurrence_end_date)->toDateString()) }}"
        >

        <label for="horizon_months">Materialize horizon (months)</label>
        <input id="horizon_months" name="horizon_months" type="number" min="1" max="60" value="{{ old('horizon_months', $definition->horizon_months ?? 3) }}">

        <div class="check-row">
            <input id="is_active" name="is_active" type="checkbox" value="1" @checked(old('is_active', $definition->is_active ?? true))>
            <label for="is_active">Active</label>
        </div>

        <div class="actions">
            <button class="dc-btn" type="submit">Save</button>
            <a class="dc-btn secondary" href="{{ route('admin.tasks.index') }}">Cancel</a>
        </div>
    </form>
@endsection
