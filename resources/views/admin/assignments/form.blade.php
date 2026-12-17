@extends('layouts.app')

@section('title', ($mode === 'create' ? 'Assign role' : 'Edit assignment').' — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">
        {{ $mode === 'create' ? 'Assign role' : 'Edit assignment' }}
    </h1>
    <p class="muted">School-scoped roles require a school; district-scoped roles must leave school empty.</p>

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
        action="{{ $mode === 'create' ? route('admin.assignments.store') : route('admin.assignments.update', $assignment) }}"
    >
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif

        <label for="user_id">User</label>
        <select id="user_id" name="user_id" required>
            @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected((int) old('user_id', $assignment->user_id) === (int) $user->id)>
                    {{ $user->display_name }}@if ($user->title) — {{ $user->title }}@endif ({{ $user->email }})
                </option>
            @endforeach
        </select>

        <label for="role_id">Role</label>
        <select id="role_id" name="role_id" required>
            @foreach ($roles as $role)
                <option value="{{ $role->id }}" @selected((int) old('role_id', $assignment->role_id) === (int) $role->id)>
                    {{ $role->name }} ({{ $role->scope }})
                </option>
            @endforeach
        </select>

        <label for="school_id">School</label>
        <select id="school_id" name="school_id">
            <option value="">— None (district scope) —</option>
            @foreach ($schools as $school)
                <option value="{{ $school->id }}" @selected((int) old('school_id', $assignment->school_id) === (int) $school->id)>
                    {{ $school->name }}
                </option>
            @endforeach
        </select>

        <div class="check-row">
            <input id="is_active" name="is_active" type="checkbox" value="1" @checked(old('is_active', $assignment->is_active ?? true))>
            <label for="is_active">Active</label>
        </div>

        <div class="actions">
            <button class="dc-btn" type="submit">Save</button>
            <a class="dc-btn secondary" href="{{ route('admin.assignments.index') }}">Cancel</a>
        </div>
    </form>
@endsection
