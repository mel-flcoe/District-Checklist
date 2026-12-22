@extends('layouts.app')

@section('title', 'School staff help — '.$branding->applicationName())

@section('content')
    @include('help.partials.nav')

    <article class="dc-help">
        <h1>School staff</h1>
        <p>Use this guide if you complete checklist work for a school or for yourself.</p>

        <h2>Sign in</h2>
        <p>Open District Checklist and choose <strong>Sign in with Microsoft</strong>. Use your district Microsoft 365 account. The app matches you by email. If sign-in fails, or the app says no active account matches your email, contact a district admin.</p>

        <h2>Home, My tasks, and Articles</h2>
        <p>After you sign in, Home shows your unread articles and any open tasks that need your action. Use <strong>My tasks</strong> for open work and for completed work you can reopen. Use <strong>Articles</strong> for district announcements. Opening an article marks it read.</p>

        <h2>Complete and reopen a task</h2>
        <p>Open a task to read the description and any links. Choose <strong>Complete</strong> when the work is done. If a completed task still appears in your history, you can reopen it.</p>
        <p>A school-mode task is finished for the school when one assigned person completes it. An individual-mode task stays open until each assigned person completes their own.</p>

        <h2>Due dates</h2>
        <p><strong>Due soon</strong> means the due date is today or within the next 7 days. <strong>Past due</strong> means the due date was before today. A task due today is due soon, not past due. Dates use the format MMM DD, YYYY, such as Dec 17, 2026.</p>

        <h2>Daily email</h2>
        <p>Once a day, school staff with qualifying assigned work get one email for tasks that are past due or due within 7 days. If your school role can view school status, that email can also list other open tasks at your assigned school. Past-due lines are marked in the email.</p>

        <h2>School status and Create task</h2>
        <p><strong>School status</strong> appears when your role can view open work at your school, including items assigned to other roles. <strong>Create task</strong> appears when your role can create a school task. A school task you create applies to the school you select. You cannot edit or delete a district task.</p>
    </article>
@endsection
