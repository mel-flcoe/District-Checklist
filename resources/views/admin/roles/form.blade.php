@extends('layouts.app')

@section('title', ($mode === 'create' ? 'Add role' : 'Edit role').' — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">
        {{ $mode === 'create' ? 'Add role' : 'Edit role' }}
    </h1>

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
        action="{{ $mode === 'create' ? route('admin.roles.store') : route('admin.roles.update', $role) }}"
    >
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif

        <label for="name">Name</label>
        <input id="name" name="name" type="text" maxlength="100" value="{{ old('name', $role->name) }}" required @disabled(! $canEditAdmin)>

        <label for="scope">Scope</label>
        <select id="scope" name="scope" required @disabled(! $canEditAdmin)>
            <option value="school" @selected(old('scope', $role->scope) === 'school')>School</option>
            <option value="district" @selected(old('scope', $role->scope) === 'district')>District</option>
        </select>

        <label for="description">Description</label>
        <textarea id="description" name="description" rows="3" @disabled(! $canEditAdmin)>{{ old('description', $role->description) }}</textarea>

        @include('admin.partials.toggle', [
            'id' => 'can_complete_own',
            'name' => 'can_complete_own',
            'label' => 'Can complete own tasks',
            'checked' => old('can_complete_own', $role->can_complete_own),
            'disabled' => ! $canEditAdmin,
        ])
        @include('admin.partials.toggle', [
            'id' => 'can_view_school_status',
            'name' => 'can_view_school_status',
            'label' => 'Can view school status',
            'checked' => old('can_view_school_status', $role->can_view_school_status),
            'disabled' => ! $canEditAdmin,
        ])
        @include('admin.partials.toggle', [
            'id' => 'can_create_school_tasks',
            'name' => 'can_create_school_tasks',
            'label' => 'Can create school tasks',
            'checked' => old('can_create_school_tasks', $role->can_create_school_tasks),
            'disabled' => ! $canEditAdmin,
        ])
        @include('admin.partials.toggle', [
            'id' => 'is_active',
            'name' => 'is_active',
            'label' => 'Active',
            'checked' => old('is_active', $role->is_active),
            'disabled' => ! $canEditAdmin,
        ])

        <div class="actions">
            @if ($canEditAdmin)
                <button class="dc-btn" type="submit">Save</button>
            @endif
            <a class="dc-btn secondary" href="{{ route('admin.roles.index') }}">Cancel</a>
        </div>
    </form>
@endsection
