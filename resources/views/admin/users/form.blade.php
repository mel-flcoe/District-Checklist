@extends('layouts.app')

@section('title', ($mode === 'create' ? 'Add user' : 'Edit user').' — Admin')

@section('content')
    @include('admin.partials.nav')

    <h1 style="margin-top:0;font-size:1.75rem;letter-spacing:-0.02em;">
        {{ $mode === 'create' ? 'Add user' : 'Edit user' }}
    </h1>
    <p class="muted">Matched to Microsoft sign-in by email only — no Entra object ID is stored.</p>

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
        action="{{ $mode === 'create' ? route('admin.users.store') : route('admin.users.update', $user) }}"
    >
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif

        <label for="first_name">First name</label>
        <input id="first_name" name="first_name" type="text" maxlength="50" value="{{ old('first_name', $user->first_name) }}" required>

        <label for="last_name">Last name</label>
        <input id="last_name" name="last_name" type="text" maxlength="50" value="{{ old('last_name', $user->last_name) }}" required>

        <label for="email">Email</label>
        <input id="email" name="email" type="email" maxlength="255" value="{{ old('email', $user->email) }}" required>

        <label for="display_name">Display name</label>
        <input id="display_name" name="display_name" type="text" maxlength="120" value="{{ old('display_name', $user->display_name) }}" placeholder="Defaults to first + last">

        <label for="title">Title</label>
        <input id="title" name="title" type="text" maxlength="128" value="{{ old('title', $user->title) }}" placeholder="Directory job title">
        <p class="muted" style="margin-top:0.35rem;">Updated from Entra ID on sign-in when Microsoft returns a different job title.</p>

        <div class="check-row">
            <input id="is_district_admin" name="is_district_admin" type="checkbox" value="1" @checked(old('is_district_admin', $user->is_district_admin))>
            <label for="is_district_admin">District Admin (app-managed)</label>
        </div>

        <div class="check-row">
            <input id="is_disabled" name="is_disabled" type="checkbox" value="1" @checked(old('is_disabled', $user->is_disabled))>
            <label for="is_disabled">Disabled</label>
        </div>

        <div class="actions">
            <button class="dc-btn" type="submit">Save</button>
            <a class="dc-btn secondary" href="{{ route('admin.users.index') }}">Cancel</a>
        </div>
    </form>
@endsection
