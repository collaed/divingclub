<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Every action here sat only behind the generic bureau route wall — any of
 * bureau_master/bureau_finance/bureau_technical could list, download, or
 * delete a full application backup (member PII, medical certs, payment
 * data), despite PermissionSeeder reserving "manage backups" for
 * bureau_master only.
 */
class BackupControllerTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function bureauFinance(): User
    {
        SpatieRole::findOrCreate('bureau_finance', 'web');
        $user = $this->createBureauUser();
        $user->syncRoles(['bureau_finance']);

        return $user;
    }

    public function test_bureau_master_can_view_backups_index(): void
    {
        $bureau = $this->createBureauUser();

        $this->actingAs($bureau)->get(route('admin.backups.index'))->assertOk();
    }

    public function test_bureau_finance_cannot_view_create_or_delete_backups(): void
    {
        $finance = $this->bureauFinance();

        $this->actingAs($finance)->get(route('admin.backups.index'))->assertStatus(403);
        $this->actingAs($finance)->post(route('admin.backups.create'))->assertStatus(403);
        $this->actingAs($finance)->delete(route('admin.backups.destroy', 'whatever.zip'))->assertStatus(403);
    }
}
