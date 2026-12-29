{{-- Cross-links between the related "settings" admin pages, styled as tabs.
     Each tab is a real route with its own permission check — nothing here
     merges data or logic from the pages it links to. --}}
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}" href="{{ route('admin.settings.index') }}">@icon('⚙️') {{ __('Settings') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.roles.*') ? 'active' : '' }}" href="{{ route('admin.roles.index') }}">@icon('🔐') {{ __('Roles & Permissions') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.guide.*') ? 'active' : '' }}" href="{{ route('admin.guide.index') }}">@icon('📖') {{ __('Admin Guide') }}</a>
    </li>
</ul>
