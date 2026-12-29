{{-- Cross-links between the related "governance" admin pages, styled as tabs.
     Each tab is a real route with its own permission check — nothing here
     merges data or logic from the pages it links to. --}}
<ul class="nav nav-tabs mb-4">
    @if(auth()->user()->isBureau())
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('kanban.*') ? 'active' : '' }}" href="{{ route('kanban.index') }}">@icon('📋') {{ __('Actions (compte-rendus)') }}</a>
        </li>
    @endif
    @if(auth()->user()->hasRole('bureau_master'))
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.votes.*') || request()->routeIs('admin.vote-groups.*') ? 'active' : '' }}" href="{{ route('admin.votes.index') }}">@icon('🗳️') {{ __('Votes') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.document-dispatch.*') ? 'active' : '' }}" href="{{ route('admin.document-dispatch.index') }}">@icon('📤') {{ __('Tracked docs') }}</a>
        </li>
    @endif
</ul>
