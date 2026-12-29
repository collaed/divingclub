{{-- Cross-links between the related "system" admin pages, styled as tabs.
     Each tab is a real route with its own permission check — nothing here
     merges data or logic from the pages it links to. --}}
<ul class="nav nav-tabs mb-4">
    @if(auth()->user()->hasRole('bureau_master'))
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.system-health.*') ? 'active' : '' }}" href="{{ route('admin.system-health.index') }}">@icon('🩺') {{ __('System Health') }}</a>
        </li>
    @endif
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.audit-logs.*') ? 'active' : '' }}" href="{{ route('admin.audit-logs.index') }}">@icon('📜') {{ __('Audit Log') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link" href="/horizon" target="_blank">@icon('⏱️') {{ __('Queue Monitor') }}</a>
    </li>
    @if(auth()->user()->hasRole('bureau_master'))
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.logins.*') ? 'active' : '' }}" href="{{ route('admin.logins.index') }}">@icon('🔑') {{ __('Login history') }}</a>
        </li>
    @endif
    @can('view analytics')
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.analytics.*') ? 'active' : '' }}" href="{{ route('admin.analytics.index') }}">@icon('📈') {{ __('Analytics') }}</a>
        </li>
    @endcan
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.backups.*') ? 'active' : '' }}" href="{{ route('admin.backups.index') }}">@icon('💾') {{ __('Backups') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.trash.*') ? 'active' : '' }}" href="{{ route('admin.trash.index') }}">@icon('🗑️') {{ __('Recycle Bin') }}</a>
    </li>
</ul>
