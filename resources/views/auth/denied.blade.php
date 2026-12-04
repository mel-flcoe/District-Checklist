@extends('layouts.app')

@section('title', 'Access denied')

@section('content')
    <h1 style="margin-top:0;">Cannot sign in</h1>
    <p style="color:#5a6577;line-height:1.55;">{{ $message }}</p>
    <p style="margin-top:1.5rem;">
        <a class="dc-btn" href="{{ route('auth.entra.redirect') }}">Try again</a>
        <a class="dc-btn secondary" href="{{ route('home') }}" style="margin-left:0.5rem;">Home</a>
    </p>
@endsection
