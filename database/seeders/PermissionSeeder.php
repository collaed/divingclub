<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Granular role-permission matrix for the Spatie roles/permissions system
 * (separate from this app's own role_id/legacy_roles — see
 * tests/Feature/Concerns/SeedsRoles.php for the same split used in tests).
 *
 * Replaces the old database/seeders/setup_permissions.php, a standalone
 * script meant to be run by hand — never part of `php artisan db:seed`, so
 * a fresh install's own bureau_master admin had no Spatie role or
 * permissions at all and was locked out of every admin page gated by
 * `role:` or `can:` route middleware.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Every permission actually referenced by route `can:` middleware
        // or a controller's $this->authorize()/->can() call — see
        // `grep -rhoE "can:[a-z ]+" routes/*.php` and the controller
        // authorize()/can() calls for how this list was compiled.
        $perms = [
            'manage members',
            'manage events',
            'manage equipment',
            'manage articles',
            'manage payments',
            'manage settings',
            'send newsletters',
            'manage backups',
            'view audit logs',
            'manage dive sites',
            'manage votes',
            'impersonate users',
            'manage roles',
            'manage partnerships',
            'send email',
            'verify documents',
            'manage seasons',
            'view email stats',
            'manage federations',
            'view analytics',
            'manage dive groups',
            'view finances',
        ];

        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $matrix = [
            'bureau_master' => $perms, // all permissions

            'bureau_technical' => [
                'manage members', 'manage events', 'manage equipment', 'manage articles',
                'manage dive sites', 'manage votes', 'send email', 'send newsletters',
                'verify documents', 'manage seasons', 'view email stats', 'view audit logs',
                'manage partnerships', 'view analytics', 'manage dive groups',
            ],

            'bureau_finance' => [
                'manage members', 'manage payments', 'send email', 'view email stats',
                'view audit logs', 'verify documents', 'view finances',
            ],

            'instructor' => [
                'manage events', 'verify documents', 'manage dive sites', 'manage dive groups',
            ],

            'technical_dir' => ['manage federations'],

            'member' => [],
            'public' => [],
        ];

        foreach ($matrix as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
        }
    }
}
