<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The Dive Group Planner (see 2026_09_11_090000_gate_unreleased_features_
 * bureau_master.php) is now ready for the rest of the bureau, not just
 * bureau_master — it's just been rebuilt with proper apnea/scuba fiche de
 * sécurité templates. Delegable permission, so no code change needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $diveGroups = Permission::firstOrCreate(['name' => 'manage dive groups', 'guard_name' => 'web']);

        Role::whereIn('name', ['bureau_finance', 'bureau_technical'])
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($diveGroups));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $diveGroups = Permission::where('name', 'manage dive groups')->first();
        if (! $diveGroups) {
            return;
        }

        Role::whereIn('name', ['bureau_finance', 'bureau_technical'])
            ->get()
            ->each(fn (Role $role) => $role->revokePermissionTo($diveGroups));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
