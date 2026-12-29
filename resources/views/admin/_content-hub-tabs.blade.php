{{-- Cross-links between the related "content" admin pages, styled as tabs.
     Each tab is a real route with its own permission check — nothing here
     merges data or logic from the pages it links to. bureau_finance has no
     'manage articles' ability, so it only sees Links/Navigation/Documents. --}}
<ul class="nav nav-tabs mb-4">
    @can('manage articles')
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.articles.*') ? 'active' : '' }}" href="{{ route('admin.articles.index') }}">@icon('📝') {{ __('Articles') }}</a>
        </li>
    @endcan
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.links.*') ? 'active' : '' }}" href="{{ route('admin.links.index') }}">@icon('🔗') {{ __('Links') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.menu-items.*') ? 'active' : '' }}" href="{{ route('admin.menu-items.index') }}">@icon('🧭') {{ __('Navigation') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.library.*') ? 'active' : '' }}" href="{{ route('admin.library.index') }}">@icon('📁') {{ __('Documents') }}</a>
    </li>
</ul>
