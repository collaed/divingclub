{{-- Cross-links between the related "diving config" admin pages, styled as
     tabs. Each tab is gated exactly like its own route/menu entry — e.g.
     bureau_finance has neither 'manage dive sites' nor 'manage federations'
     nor 'manage partnerships', so only Event Automation (plain bureau-role
     gate, no extra ability) shows for that role. technical_dir (not a
     bureau role) can also land here via its own delegated menu and must
     only ever see Federations, which is the one tab its own permission
     unlocks. --}}
<ul class="nav nav-tabs mb-4">
    @can('manage federations')
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.federations.*') ? 'active' : '' }}" href="{{ route('admin.federations.index') }}">@icon('🎖️') {{ __('Federations') }}</a>
        </li>
    @endcan
    @can('manage dive sites')
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.dive-sites.*') ? 'active' : '' }}" href="{{ route('admin.dive-sites.index') }}">@icon('🤿') {{ __('Dive Sites') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.dive-group-rules.*') ? 'active' : '' }}" href="{{ route('admin.dive-group-rules.index') }}">@icon('📋') {{ __('Dive Group Rules') }}</a>
        </li>
    @endcan
    @if(auth()->user()->isBureau())
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.event-automation-rules.*') ? 'active' : '' }}" href="{{ route('admin.event-automation-rules.index') }}">@icon('🤖') {{ __('Event Automation') }}</a>
        </li>
    @endif
    @can('manage partnerships')
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.partnerships.*') ? 'active' : '' }}" href="{{ route('admin.partnerships.index') }}">@icon('🤝') {{ __('Partners') }}</a>
        </li>
    @endcan
</ul>
