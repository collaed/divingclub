<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The install wizard runs once against a genuinely empty app: it rewrites
 * the real .env and repoints the default DB connection at runtime
 * (DB::purge()/reconnect()), bypassing RefreshDatabase's usual per-test
 * transaction entirely. This test sandboxes both the real .env and the
 * dev sqlite file (backed up in setUp, restored in tearDown) so running it
 * can't corrupt the local dev environment or leak a repointed connection
 * into later tests.
 */
class InstallWizardTest extends TestCase
{
    private string $envPath;

    private ?string $envBackup;

    private string $sqlitePath;

    private ?string $sqliteBackup;

    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->envPath = base_path('.env');
        $this->envBackup = file_exists($this->envPath) ? file_get_contents($this->envPath) : null;
        $this->sqlitePath = database_path('database.sqlite');
        $this->sqliteBackup = file_exists($this->sqlitePath) ? file_get_contents($this->sqlitePath) : null;
        $this->originalConnection = config('database.default');

        // The installer only touch()es a sqlite file into existence when
        // there's none yet — it reuses whatever's already there otherwise,
        // so the dev sqlite file (however stale/broken) must be cleared to
        // genuinely exercise a fresh install.
        @unlink($this->sqlitePath);
        @unlink(storage_path('installed.lock'));
    }

    protected function tearDown(): void
    {
        if ($this->envBackup !== null) {
            file_put_contents($this->envPath, $this->envBackup);
        }
        if ($this->sqliteBackup !== null) {
            file_put_contents($this->sqlitePath, $this->sqliteBackup);
        } else {
            @unlink($this->sqlitePath);
        }
        @unlink(storage_path('installed.lock'));

        config(['database.default' => $this->originalConnection]);
        DB::purge();
        DB::reconnect();

        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'db_driver' => 'sqlite',
            'app_name' => 'Demo Diving Club',
            'admin_email' => 'owner@example.com',
            'admin_password' => 'password123',
            'locales' => ['en'],
        ], $overrides);
    }

    public function test_pgsql_requires_connection_fields(): void
    {
        $this->post(route('install.run'), $this->payload(['db_driver' => 'pgsql']))
            ->assertSessionHasErrors(['db_host', 'db_port', 'db_database', 'db_username']);
    }

    public function test_mysql_requires_connection_fields(): void
    {
        $this->post(route('install.run'), $this->payload(['db_driver' => 'mysql']))
            ->assertSessionHasErrors(['db_host', 'db_port', 'db_database', 'db_username']);
    }

    public function test_sqlite_does_not_require_connection_fields(): void
    {
        $this->post(route('install.run'), $this->payload())
            ->assertSessionDoesntHaveErrors(['db_host', 'db_port', 'db_database', 'db_username']);
    }

    public function test_a_fresh_install_creates_a_working_admin_account_not_the_seeded_default(): void
    {
        $response = $this->post(route('install.run'), $this->payload());

        $response->assertRedirect('/');
        $this->assertFileExists(storage_path('installed.lock'));

        $admin = User::where('primary_email', 'owner@example.com')->first();
        $this->assertNotNull($admin, 'the operator-provided admin account was not created');
        $this->assertSame('owner', $admin->username);
        $this->assertTrue(Hash::check('password123', $admin->password));
        $this->assertSame('bureau_master', Role::find($admin->role_id)?->slug);

        // role_id above is this app's own display/identity field — admin
        // routes are gated by Spatie's separate roles/permissions, which a
        // fresh install previously never set up at all (no PermissionSeeder
        // in the seed chain, no assignRole() on the created admin), locking
        // every bureau_master out of every admin page after installing.
        $this->assertTrue($admin->hasRole('bureau_master'));
        $this->assertTrue($admin->can('manage members'));
        $this->assertTrue($admin->can('view analytics'));

        // The seeded placeholder must not survive as a second, predictable-password account.
        $this->assertSame(0, User::where('primary_email', 'admin@divingclub.eu')->count());
    }

    /**
     * EnsureInstalled lets every /install* request through unconditionally,
     * so index()'s own "already installed" redirect is not a real gate on
     * this POST action — a direct POST (no form, no browser) reaches run()
     * regardless. Without its own check, this would rewrite the live .env's
     * database connection and plant a bureau_master account under the
     * caller's own email/password on an already-installed app.
     */
    public function test_run_refuses_on_an_already_installed_app_even_without_visiting_the_wizard_page_first(): void
    {
        $role = Role::firstOrCreate(['slug' => 'bureau_master'], ['name' => 'Bureau Master']);
        $existingAdmin = User::create([
            'username' => 'real-admin', 'primary_email' => 'real-admin@example.com',
            'password' => Hash::make('whatever-the-real-password-is'), 'role_id' => $role->id,
            'status_id' => null, 'email_verified_at' => now(),
        ]);
        $envBefore = file_get_contents($this->envPath);

        $this->post(route('install.run'), $this->payload([
            'admin_email' => 'attacker@evil.example',
            'admin_password' => 'attackercontrolled',
        ]))->assertForbidden();

        $this->assertFileDoesNotExist(storage_path('installed.lock'));
        $this->assertSame($envBefore, file_get_contents($this->envPath));
        $this->assertSame(0, User::where('primary_email', 'attacker@evil.example')->count());
        $this->assertTrue(Hash::check('whatever-the-real-password-is', $existingAdmin->fresh()->password));
    }
}
