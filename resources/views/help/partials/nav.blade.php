<nav class="dc-help-nav" aria-label="Help guides">
    <a class="dc-link" href="{{ route('help.index') }}" @if (request()->routeIs('help.index')) aria-current="page" @endif>Help home</a>
    <a class="dc-link" href="{{ route('help.school-staff') }}" @if (request()->routeIs('help.school-staff')) aria-current="page" @endif>School staff</a>
    <a class="dc-link" href="{{ route('help.school-managers') }}" @if (request()->routeIs('help.school-managers')) aria-current="page" @endif>School managers</a>
    <a class="dc-link" href="{{ route('help.district') }}" @if (request()->routeIs('help.district')) aria-current="page" @endif>District users</a>
</nav>
