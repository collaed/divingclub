{{-- Cross-links between the related "people & compliance" admin pages,
     styled as tabs. Each tab is a real route — nothing here merges data or
     logic from the pages it links to. --}}
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.guardians.*') ? 'active' : '' }}" href="{{ route('admin.guardians.index') }}">@icon('👨‍👧') {{ __('Minors & Consent') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.trial-requests.*') ? 'active' : '' }}" href="{{ route('admin.trial-requests.index') }}">@icon('🐠') {{ __('Trial Requests') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.medical-review.*') ? 'active' : '' }}" href="{{ route('admin.medical-review.index') }}">@icon('🩺') {{ __('Medical Review') }}</a>
    </li>
</ul>
