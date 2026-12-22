@extends('layouts.app')

@section('title', 'School manager help — '.$branding->applicationName())

@section('content')
    @include('help.partials.nav')

    <article class="dc-help">
        <h1>School managers</h1>
        <p>A school manager is a District Manager or District View user named on that school. School staff cannot be named as a school manager. A school may have no manager.</p>

        <h2>Review your schools</h2>
        <p>On School status and on the admin dashboard, turn on <strong>Only schools I manage</strong> to narrow the list. Leave it off to see every school your district access allows.</p>
        <p>Open a school name to see the people and roles at that school. Use the print report for open work that is pending, due soon, or past due.</p>

        <h2>Past-due email copies</h2>
        <p>When a daily email includes a past-due item, the school manager is copied if a manager is set. Managing a school does not by itself add other people's school tasks to your own daily email.</p>

        <h2>District View and District Manager</h2>
        <p>A District View manager can review the schools they manage and cannot change data. A District Manager can update district records. A District Manager receives a daily digest only when they manage at least one school.</p>
    </article>
@endsection
