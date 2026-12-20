<nav class="dc-admin-nav no-print" aria-label="Admin">
    <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>Dashboard</a>
    <a href="{{ route('admin.schools.index') }}" @class(['active' => request()->routeIs('admin.schools.*')])>Schools</a>
    <a href="{{ route('admin.tasks.index') }}" @class(['active' => request()->routeIs('admin.tasks.*')])>Tasks</a>
    <a href="{{ route('admin.articles.index') }}" @class(['active' => request()->routeIs('admin.articles.*')])>Articles</a>
    <a href="{{ route('admin.users.index') }}" @class(['active' => request()->routeIs('admin.users.*') || request()->routeIs('admin.notifications.*')])>Users</a>
    <a href="{{ route('admin.roles.index') }}" @class(['active' => request()->routeIs('admin.roles.*')])>Roles</a>
    <a href="{{ route('admin.assignments.index') }}" @class(['active' => request()->routeIs('admin.assignments.*')])>Assignments</a>
    <a href="{{ route('admin.settings.edit') }}" @class(['active' => request()->routeIs('admin.settings.*')])>Settings</a>
    @if ($canEditAdmin ?? false)
        <a href="{{ route('admin.import.index') }}" @class(['active' => request()->routeIs('admin.import.*')])>Import/Export</a>
    @endif
    @if ($canViewActivityLogs ?? false)
        <a href="{{ route('admin.email-log.index') }}" @class(['active' => request()->routeIs('admin.email-log.*')])>Email log</a>
        <a href="{{ route('admin.article-reads.index') }}" @class(['active' => request()->routeIs('admin.article-reads.*')])>Article reads</a>
    @endif
</nav>
@include('admin.partials.readonly-banner')
