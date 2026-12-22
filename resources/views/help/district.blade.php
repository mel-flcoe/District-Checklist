@extends('layouts.app')

@section('title', 'District user help — '.$branding->applicationName())

@section('content')
    @include('help.partials.nav')

    <article class="dc-help">
        <h1>District users</h1>
        <p>District View, District Manager, and District Admin can open Admin and School status for every school. After sign-in, those users land on the admin dashboard.</p>

        @if ($accessSummary)
            <p class="dc-help-access">{{ $accessSummary }}</p>
        @endif

        <h2>Dashboard</h2>
        <p>Each school tile or row shows open tasks due within 7 days and past due. A school turns red when any task is past due, and green otherwise. The schools-by-tasks grid shows status across active schools. School managers can limit the dashboard to the schools they manage.</p>

        <h2>Who can do what</h2>
        <div class="dc-table-wrap">
            <table class="dc-table dc-table--stack">
                <thead>
                    <tr>
                        <th>Access</th>
                        <th>Can open</th>
                        <th>Cannot do</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td data-label="Access">District View</td>
                        <td data-label="Can open">Admin screens, read only. May manage a school and filter lists to managed schools.</td>
                        <td data-label="Cannot do">Change data, create a school task, or open Import/Export.</td>
                    </tr>
                    <tr>
                        <td data-label="Access">District Manager</td>
                        <td data-label="Can open">The same screens, plus create, edit, Import/Export, and Create task. May manage a school.</td>
                        <td data-label="Cannot do">Assign District Admin, open Email log or Article reads, or send a person's daily notification, unless they also have District Admin.</td>
                    </tr>
                    <tr>
                        <td data-label="Access">District Admin</td>
                        <td data-label="Can open">The same read screens, plus Email log, Article reads, and Send notification on a user page.</td>
                        <td data-label="Cannot do">Day-to-day edits, Import/Export, or saving the District Admin flag, unless they also have District Manager. They cannot be named as a school manager unless they also have District Manager or District View.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p>District View cannot be combined with District Manager or District Admin. A person may hold both District Manager and District Admin.</p>

        <h2>Admin screens</h2>
        <ul>
            <li><strong>Schools</strong> — names, codes, active status, and an optional manager.</li>
            <li><strong>Users</strong> — people who can sign in, matched by email. Names and title can refresh from Microsoft on sign-in.</li>
            <li><strong>Roles and assignments</strong> — what a role may do, and who holds that role at a school or across the district.</li>
            <li><strong>Tasks</strong> — district tasks, school or individual completion, and due dates. Monthly and yearly tasks follow a fixed calendar.</li>
            <li><strong>Articles</strong> — announcements for everyone or for selected roles.</li>
            <li><strong>Settings</strong> — organization name, logo, favicon, digest introduction, and send time.</li>
            <li><strong>Import/Export</strong> — District Managers can import schools, users, district tasks, and role assignments, and export task definitions. Do not include Entra object IDs.</li>
            <li><strong>Email log and Article reads</strong> — District Admin only.</li>
        </ul>

        <h2>Daily email</h2>
        <p>School staff with qualifying assigned work get one email a day for tasks past due or due within 7 days. A school-scoped role that can view school status also adds other open tasks at that assigned school. District View and District Admin do not receive the daily email just because they can see every school. A District Manager receives it only when they manage at least one school. Past-due emails copy the school manager when one is set, and only when the notice includes a past-due item.</p>
    </article>
@endsection
