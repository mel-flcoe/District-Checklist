@extends('layouts.app')

@section('title', 'Add user — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">Add user</h1>
    <p class="muted">Matched to Microsoft sign-in by email only — no Entra object ID is stored.</p>

    @if ($errors->any())
        <ul class="error-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form class="dc-form" method="post" action="{{ route('admin.users.store') }}">
        @csrf

        <label for="first_name">First name</label>
        <input id="first_name" name="first_name" type="text" maxlength="50" value="{{ old('first_name', $user->first_name) }}" required @disabled(! $canEditAdmin)>

        <label for="last_name">Last name</label>
        <input id="last_name" name="last_name" type="text" maxlength="50" value="{{ old('last_name', $user->last_name) }}" required @disabled(! $canEditAdmin)>

        <label for="email">Email</label>
        <input id="email" name="email" type="email" maxlength="255" value="{{ old('email', $user->email) }}" required @disabled(! $canEditAdmin)>

        <label for="display_name">Display name</label>
        <input id="display_name" name="display_name" type="text" maxlength="120" value="{{ old('display_name', $user->display_name) }}" placeholder="Defaults to first + last" @disabled(! $canEditAdmin)>

        <label for="title">Title</label>
        <input id="title" name="title" type="text" maxlength="128" value="{{ old('title', $user->title) }}" placeholder="Directory job title" @disabled(! $canEditAdmin)>
        <p class="muted" style="margin-top:0.35rem;">Names and title are updated from Entra ID on sign-in when Microsoft returns a different value.</p>

        @include('admin.partials.toggle', [
            'id' => 'is_district_manager',
            'name' => 'is_district_manager',
            'label' => 'District Manager (app-managed)',
            'checked' => old('is_district_manager', $user->is_district_manager),
            'disabled' => ! $canEditAdmin,
        ])

        @if ($canAssignDistrictAdmin)
            @include('admin.partials.toggle', [
                'id' => 'is_district_admin',
                'name' => 'is_district_admin',
                'label' => 'District Admin (elevated, app-managed)',
                'checked' => old('is_district_admin', $user->is_district_admin),
                'disabled' => ! $canEditAdmin,
            ])
        @endif

        @include('admin.partials.toggle', [
            'id' => 'is_district_view',
            'name' => 'is_district_view',
            'label' => 'District View (app-managed, read-only)',
            'checked' => old('is_district_view', $user->is_district_view),
            'disabled' => ! $canEditAdmin,
        ])

        @include('admin.partials.toggle', [
            'id' => 'is_disabled',
            'name' => 'is_disabled',
            'label' => 'Disabled',
            'checked' => old('is_disabled', $user->is_disabled),
            'disabled' => ! $canEditAdmin,
        ])

        <div class="actions">
            @if ($canEditAdmin)
                <button class="dc-btn" type="submit">Save</button>
            @endif
            <a class="dc-btn secondary" href="{{ route('admin.users.index') }}">Cancel</a>
        </div>
    </form>

    @include('admin.users.partials.exclusive-flags')
@endsection
