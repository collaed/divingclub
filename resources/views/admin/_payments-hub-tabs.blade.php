{{-- Cross-links between the Payments page and its related tools, styled as
     tabs. Each tab is a real route with its own permission check — nothing
     here merges data or logic from the pages it links to. --}}
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.payments.index') ? 'active' : '' }}" href="{{ route('admin.payments.index') }}">@icon('💶') {{ __('Payments') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.payments.renewals') ? 'active' : '' }}" href="{{ route('admin.payments.renewals') }}">@icon('🔄') {{ __('Membership renewals') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.payments.reconciliation') ? 'active' : '' }}" href="{{ route('admin.payments.reconciliation') }}">@icon('🏦') {{ __('Bank Reconciliation') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.payments.checklist') ? 'active' : '' }}" href="{{ route('admin.payments.checklist') }}">@icon('✅') {{ __('Action Checklist') }}</a>
    </li>
</ul>
