<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Bureau sidebar menu catalog
    |--------------------------------------------------------------------------
    |
    | Mirrors the menu entries in the bureau_master branch of
    | resources/views/components/admin-sidebar.blade.php. Used only by
    | Admin\AnalyticsController::menuUsage() to report how often each menu
    | item is actually opened (via MenuUsageDailyStat) — the sidebar itself
    | does not read this file, so keep the two in sync by hand whenever a
    | menu item is added, renamed, or removed.
    |
    */

    'items' => [
        ['group' => 'People', 'icon' => '📊', 'label' => 'Dashboard', 'route' => 'admin.dashboard.index'],
        ['group' => 'People', 'icon' => '👥', 'label' => 'Members', 'route' => 'admin.members.index'],
        ['group' => 'People', 'icon' => '👨‍👧', 'label' => 'Minors', 'route' => 'admin.guardians.index'],
        ['group' => 'People', 'icon' => '🐠', 'label' => 'Trials', 'route' => 'admin.trial-requests.index'],

        ['group' => 'Finance', 'icon' => '📅', 'label' => 'Seasons', 'route' => 'admin.seasons.index'],
        ['group' => 'Finance', 'icon' => '💶', 'label' => 'Payments', 'route' => 'admin.payments.index'],
        ['group' => 'Finance', 'icon' => '📋', 'label' => 'Audit', 'route' => 'admin.audit-finances'],

        ['group' => 'Content', 'icon' => '📝', 'label' => 'Articles', 'route' => 'admin.articles.index'],
        ['group' => 'Content', 'icon' => '📁', 'label' => 'Documents', 'route' => 'admin.library.index'],
        ['group' => 'Content', 'icon' => '📧', 'label' => 'Email', 'route' => 'admin.email.index'],
        ['group' => 'Content', 'icon' => '✉️', 'label' => 'Mail Aliases', 'route' => 'admin.mail-aliases.index'],
        ['group' => 'Content', 'icon' => '📇', 'label' => 'Mailing List Contacts', 'route' => 'admin.mail-list-contacts.index'],
        ['group' => 'Content', 'icon' => '📬', 'label' => 'Newsletters', 'route' => 'admin.newsletters.index'],
        ['group' => 'Content', 'icon' => '📤', 'label' => 'Tracked docs', 'route' => 'admin.document-dispatch.index'],
        ['group' => 'Content', 'icon' => '🗳️', 'label' => 'Votes', 'route' => 'admin.votes.index'],

        ['group' => 'Diving', 'icon' => '🎖️', 'label' => 'Federations', 'route' => 'admin.federations.index'],
        ['group' => 'Diving', 'icon' => '🤿', 'label' => 'Equipment', 'route' => 'admin.equipment.index'],
        ['group' => 'Diving', 'icon' => '🗺️', 'label' => 'Dive Sites', 'route' => 'admin.dive-sites.index'],
        ['group' => 'Diving', 'icon' => '🤝', 'label' => 'Partners', 'route' => 'admin.partnerships.index'],

        ['group' => 'System', 'icon' => '⚙️', 'label' => 'Settings', 'route' => 'admin.settings.index'],
        ['group' => 'System', 'icon' => '🔐', 'label' => 'Roles', 'route' => 'admin.roles.index'],
        ['group' => 'System', 'icon' => '💾', 'label' => 'Backups', 'route' => 'admin.backups.index'],
        ['group' => 'System', 'icon' => '📜', 'label' => 'Audit Log', 'route' => 'admin.audit-logs.index'],
        ['group' => 'System', 'icon' => '🗑️', 'label' => 'Recycle Bin', 'route' => 'admin.trash.index'],
        ['group' => 'System', 'icon' => '🔑', 'label' => 'Login history', 'route' => 'admin.logins.index'],
        ['group' => 'System', 'icon' => '📈', 'label' => 'Analytics', 'route' => 'admin.analytics.index'],
        ['group' => 'System', 'icon' => '📖', 'label' => 'Guide', 'route' => 'admin.guide.index'],
    ],

];
