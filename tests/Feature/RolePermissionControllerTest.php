<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * RolePermissionController used to only sit behind the generic
 * bureau_master|bureau_finance|bureau_technical route gate — any of those
 * three roles could grant itself (or anyone) "manage roles"/"impersonate
 * users" via these endpoints, even though the permission matrix
 * (PermissionSeeder) only ever assigns "manage roles" to bureau_master.
 */
class RolePermissionControllerTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_bureau_master_can_view_roles(): void
    {
        $bureau = $this->createBureauUser();

        $this->actingAs($bureau)->get(route('admin.roles.index'))->assertOk();
    }

    public function test_bureau_finance_cannot_view_or_edit_roles(): void
    {
        $finance = $this->bureauFinanceUser();
        $role = SpatieRole::findByName('member', 'web');

        $this->actingAs($finance)->get(route('admin.roles.index'))->assertStatus(403);
        $this->actingAs($finance)->put(route('admin.roles.update'), ['roles' => []])->assertStatus(403);
        $this->actingAs($finance)->get(route('admin.roles.members', $role))->assertStatus(403);
        $this->actingAs($finance)->post(route('admin.roles.add-member', $role), ['user_id' => $finance->id])->assertStatus(403);
        $this->actingAs($finance)->delete(route('admin.roles.remove-member', [$role, $finance]))->assertStatus(403);
    }

    private function bureauFinanceUser(): User
    {
        SpatieRole::findOrCreate('bureau_finance', 'web');
        $user = $this->createBureauUser();
        $user->syncRoles(['bureau_finance']);

        return $user;
    }
}
