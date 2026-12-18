@extends('layouts.app')

@section('title', ($mode === 'create' ? 'Add school' : 'Edit school').' — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">
        {{ $mode === 'create' ? 'Add school' : 'Edit school' }}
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
        action="{{ $mode === 'create' ? route('admin.schools.store') : route('admin.schools.update', $school) }}"
    >
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif

        <label for="name">Name</label>
        <input id="name" name="name" type="text" maxlength="100" value="{{ old('name', $school->name) }}" required @disabled(! $canEditAdmin)>

        <label for="code">Code</label>
        <input id="code" name="code" type="text" maxlength="20" value="{{ old('code', $school->code) }}" @disabled(! $canEditAdmin)>

        <label for="manager_user_id">Manager</label>
        <select id="manager_user_id" name="manager_user_id" @disabled(! $canEditAdmin)>
            <option value="">No manager</option>
            @foreach ($managers as $manager)
                <option value="{{ $manager->id }}" @selected((int) old('manager_user_id', $school->manager_user_id) === (int) $manager->id)>
                    {{ $manager->display_name }} ({{ $manager->email }})
                </option>
            @endforeach
        </select>
        <p class="muted" style="margin-top:0.35rem;">Optional. If set, the manager must be a District Manager or District View user.</p>

        @include('admin.partials.toggle', [
            'id' => 'is_active',
            'name' => 'is_active',
            'label' => 'Active',
            'checked' => old('is_active', $school->is_active),
            'disabled' => ! $canEditAdmin,
        ])

        <div class="actions">
            @if ($canEditAdmin)
                <button class="dc-btn" type="submit">Save</button>
            @endif
            <a class="dc-btn secondary" href="{{ route('admin.schools.index') }}">Cancel</a>
        </div>
    </form>
@endsection
