<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\PurgeExpiredMemberData;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\ThemeSetting;
use App\Models\User;
use App\Services\GdprErasureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class PurgeExpiredMemberDataTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_it_erases_a_member_inactive_longer_than_the_configured_retention(): void
    {
        ThemeSetting::set('member_data_retention_years', '3');
        $former = MemberStatus::create(['name' => 'Ancien membre', 'slug' => 'former']);

        $longLapsed = $this->memberWithStatus($former->id);
        $longLapsed->forceFill(['status_became_inactive_at' => now()->subYears(4)])->saveQuietly();

        $recentlyLapsed = $this->memberWithStatus($former->id);
        $recentlyLapsed->forceFill(['status_became_inactive_at' => now()->subMonths(6)])->saveQuietly();

        $active = MemberStatus::create(['name' => 'Actif', 'slug' => 'actif']);
        $stillActive = $this->memberWithStatus($active->id);

        (new PurgeExpiredMemberData)->handle(app(GdprErasureService::class));

        $this->assertNotNull($longLapsed->fresh()->deleted_at);
        $this->assertSame('ERASED', $longLapsed->fresh()->detail->first_name);

        $this->assertNull($recentlyLapsed->fresh()->deleted_at);
        $this->assertNull($stillActive->fresh()->deleted_at);
    }

    public function test_retention_years_set_to_zero_disables_the_purge(): void
    {
        ThemeSetting::set('member_data_retention_years', '0');
        $former = MemberStatus::create(['name' => 'Ancien membre', 'slug' => 'former']);

        $longLapsed = $this->memberWithStatus($former->id);
        $longLapsed->forceFill(['status_became_inactive_at' => now()->subYears(10)])->saveQuietly();

        (new PurgeExpiredMemberData)->handle(app(GdprErasureService::class));

        $this->assertNull($longLapsed->fresh()->deleted_at);
    }

    private function memberWithStatus(int $statusId): User
    {
        $user = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'm'.uniqid().'@test.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => $statusId, 'email_verified_at' => now(),
        ]);
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Lapsed', 'last_name' => 'Member']);

        return $user;
    }
}
