{{-- Cross-links between the related "communications" admin pages, styled
     as tabs. Each tab is a real route with its own permission check —
     nothing here merges data or logic from the pages it links to.
     bureau_finance has no 'send newsletters' ability, so it only sees
     the other four. --}}
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.email.*') ? 'active' : '' }}" href="{{ route('admin.email.index') }}">@icon('📧') {{ __('Email') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.mail-aliases.*') ? 'active' : '' }}" href="{{ route('admin.mail-aliases.index') }}">@icon('✉️') {{ __('Mail Aliases') }}</a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.mail-list-contacts.*') ? 'active' : '' }}" href="{{ route('admin.mail-list-contacts.index') }}">@icon('📇') {{ __('Mailing List Contacts') }}</a>
    </li>
    @can('send newsletters')
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.newsletters.*') ? 'active' : '' }}" href="{{ route('admin.newsletters.index') }}">@icon('📬') {{ __('Newsletters') }}</a>
        </li>
    @endcan
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.email-stats') ? 'active' : '' }}" href="{{ route('admin.email-stats') }}">@icon('📊') {{ __('Email Stats') }}</a>
    </li>
</ul>
