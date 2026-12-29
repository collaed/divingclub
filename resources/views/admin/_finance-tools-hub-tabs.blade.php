{{-- Cross-links between the related "finance tools" admin pages, styled as
     tabs. Each tab is a real route with its own permission check — nothing
     here merges data or logic from the pages it links to. --}}
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.seasons.*') ? 'active' : '' }}" href="{{ route('admin.seasons.index') }}">@icon('📅') {{ __('Seasons') }}</a>
    </li>
    @can('view finances')
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.audit-finances') ? 'active' : '' }}" href="{{ route('admin.audit-finances') }}">@icon('📋') {{ __('Financial Audit') }}</a>
        </li>
    @endcan
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.annual-report') ? 'active' : '' }}" href="{{ route('admin.annual-report') }}">@icon('📈') {{ __('Annual Report') }}</a>
    </li>
    @if(auth()->user()->hasRole('bureau_master'))
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.ledger.*') ? 'active' : '' }}" href="{{ route('admin.ledger.index') }}">@icon('🏦') {{ __('Ledger') }}</a>
        </li>
    @endif
</ul>
