<?php

namespace Tests\Feature\Concerns;

use App\Models\MemberDetail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Seeds minimal roles and permissions needed for admin controller tests.
 */
trait SeedsRoles
{
    protected function seedRoles(): void
    {
        $roleTable = \Schema::hasTable('legacy_roles') ? 'legacy_roles' : 'roles';
        DB::table($roleTable)->insertOrIgnore(['id' => 2, 'name' => 'Member', 'slug' => 'member']);
        DB::table($roleTable)->insertOrIgnore(['id' => 6, 'name' => 'Bureau Master', 'slug' => 'bureau_master']);
        DB::table('member_statuses')->insertOrIgnore(['id' => 1, 'name' => 'Active', 'slug' => 'active']);

        // PostgreSQL does not advance a table's identity sequence when rows are
        // inserted with an explicit id, so a later id-less insert (e.g.
        // MemberStatus::firstOrCreate) would reuse id 1 and collide. Realign the
        // sequences to the current max id. No-op on MySQL/SQLite.
        $this->syncSequence($roleTable);
        $this->syncSequence('member_statuses');

        $bureauRole = SpatieRole::findOrCreate('bureau_master', 'web');
        SpatieRole::findOrCreate('bureau_finance', 'web');
        SpatieRole::findOrCreate('bureau_technical', 'web');
        SpatieRole::findOrCreate('instructor', 'web');
        SpatieRole::findOrCreate('instructor_apnea', 'web');
        SpatieRole::findOrCreate('member', 'web');

        // Give bureau_master all permissions used in admin tests. Deliberately
        // NOT the full real-world set — MenuItemControllerTest relies on
        // bureau_master's fixture excluding 'manage articles' specifically,
        // to get a role that clears the route gate but should still be
        // denied by a controller's own authorize() check.
        $permissions = ['manage seasons', 'manage events', 'manage members', 'manage settings', 'send email', 'view finances', 'manage federations', 'manage equipment', 'view analytics', 'manage partnerships', 'manage dive groups', 'manage roles', 'impersonate users', 'manage payments', 'manage backups'];
        foreach ($permissions as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $bureauRole->syncPermissions($permissions);

        // Permission rows referenced by bureau_finance/bureau_technical below
        // only — kept out of bureau_master's own sync above (see comment there).
        foreach (['manage articles', 'manage dive sites', 'manage votes', 'send newsletters', 'verify documents', 'view audit logs', 'view email stats'] as $p) {
            Permission::findOrCreate($p, 'web');
        }

        // A data migration (migrate_roles_to_spatie_permissions) grants these
        // two roles a much broader permission set than PermissionSeeder's
        // matrix — on a real deploy, PermissionSeeder's syncPermissions()
        // overwrites that (confirmed against staging), but tests never run
        // PermissionSeeder, so without this they'd test against stale,
        // over-permissive roles that don't match production. Base values
        // copied from database/seeders/PermissionSeeder.php's matrix, plus
        // 'manage dive groups' for both roles — granted on top by a later,
        // deliberate migration (grant_bureau_dive_group_planner_access) that
        // PermissionSeeder's matrix hasn't caught up with yet.
        SpatieRole::findByName('bureau_finance', 'web')->syncPermissions([
            'manage members', 'manage payments', 'send email', 'view email stats',
            'view audit logs', 'verify documents', 'view finances', 'manage dive groups',
        ]);
        SpatieRole::findByName('bureau_technical', 'web')->syncPermissions([
            'manage members', 'manage events', 'manage equipment', 'manage articles',
            'manage dive sites', 'manage votes', 'send email', 'send newsletters',
            'verify documents', 'manage seasons', 'view email stats', 'view audit logs',
            'manage partnerships', 'view analytics', 'manage dive groups',
        ]);
    }

    /**
     * Realign a PostgreSQL identity sequence to the table's current max id.
     * No-op on any other database driver.
     */
    protected function syncSequence(string $table): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            "SELECT setval(pg_get_serial_sequence(?, 'id'), COALESCE((SELECT MAX(id) FROM {$table}), 1))",
            [$table]
        );
    }

    protected function createBureauUser(): User
    {
        $roleTable = \Schema::hasTable('legacy_roles') ? 'legacy_roles' : 'roles';
        $roleId = DB::table($roleTable)->where('slug', 'bureau_master')->value('id') ?? 6;

        $user = User::create([
            'username' => 'bureau'.uniqid(),
            'primary_email' => 'bureau'.uniqid().'@test.com',
            'password' => 'Password1',
            'role_id' => $roleId,
            'status_id' => 1,
            'email_verified_at' => now(),
        ]);
        $user->assignRole('bureau_master');
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Admin', 'last_name' => 'Test']);

        return $user;
    }

    protected function createMemberUser(): User
    {
        $roleTable = \Schema::hasTable('legacy_roles') ? 'legacy_roles' : 'roles';
        $roleId = DB::table($roleTable)->where('slug', 'member')->value('id') ?? 2;

        $user = User::create([
            'username' => 'member'.uniqid(),
            'primary_email' => 'member'.uniqid().'@test.com',
            'password' => 'Password1',
            'role_id' => $roleId,
            'status_id' => 1,
            'email_verified_at' => now(),
        ]);
        $user->assignRole('member');
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Member', 'last_name' => 'Test']);

        return $user;
    }
}
