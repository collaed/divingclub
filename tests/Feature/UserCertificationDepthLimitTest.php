<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CertificationLevel;
use App\Models\DivingPrerogative;
use App\Models\Federation;
use App\Models\MemberDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * User::certificationDepthLimit() is the certification-side depth ceiling —
 * separate from any medical restriction — sourced from the (seeded but,
 * until now, never displayed) DivingPrerogative.max_depth data already
 * linked to each CertificationLevel.
 */
class UserCertificationDepthLimitTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function memberWithCert(CertificationLevel $cert): User
    {
        $user = User::factory()->create();
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'T', 'last_name' => 'U']);
        $user->certificationLevels()->attach($cert->id, ['obtained_date' => now()]);

        return $user;
    }

    public function test_returns_the_deepest_prerogative_linked_to_the_members_certification(): void
    {
        $fed = Federation::create(['acronym' => 'FFESSM', 'full_name' => 'FFESSM', 'visibility' => 'active']);
        $n2 = CertificationLevel::create(['federation_id' => $fed->id, 'code' => 'N2', 'name' => 'Niveau 2', 'category' => 'diver', 'discipline' => 'scuba']);
        $shallow = DivingPrerogative::create(['code' => 'PE-20', 'name' => 'Encadré 20m', 'type' => 'supervised', 'max_depth' => 20]);
        $deep = DivingPrerogative::create(['code' => 'PA-20', 'name' => 'Autonome 20m', 'type' => 'autonomous', 'max_depth' => 20]);
        $n2->prerogatives()->attach([$shallow->id, $deep->id]);

        $user = $this->memberWithCert($n2);

        $this->assertSame(20, $user->certificationDepthLimit());
    }

    public function test_returns_the_max_across_multiple_certifications(): void
    {
        $fed = Federation::create(['acronym' => 'FFESSM', 'full_name' => 'FFESSM', 'visibility' => 'active']);
        $n1 = CertificationLevel::create(['federation_id' => $fed->id, 'code' => 'N1', 'name' => 'Niveau 1', 'category' => 'diver', 'discipline' => 'scuba']);
        $n3 = CertificationLevel::create(['federation_id' => $fed->id, 'code' => 'N3', 'name' => 'Niveau 3', 'category' => 'diver', 'discipline' => 'scuba']);
        $shallow = DivingPrerogative::create(['code' => 'PE-20', 'name' => 'Encadré 20m', 'type' => 'supervised', 'max_depth' => 20]);
        $deep = DivingPrerogative::create(['code' => 'PA-60', 'name' => 'Autonome 60m', 'type' => 'autonomous', 'max_depth' => 60]);
        $n1->prerogatives()->attach($shallow->id);
        $n3->prerogatives()->attach([$shallow->id, $deep->id]);

        $user = User::factory()->create();
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'T', 'last_name' => 'U']);
        $user->certificationLevels()->attach([$n1->id, $n3->id], ['obtained_date' => now()]);

        $this->assertSame(60, $user->certificationDepthLimit());
    }

    public function test_returns_null_when_no_certification_has_a_mapped_prerogative(): void
    {
        $fed = Federation::create(['acronym' => 'LIFRAS', 'full_name' => 'LIFRAS', 'visibility' => 'active']);
        $unmapped = CertificationLevel::create(['federation_id' => $fed->id, 'code' => '1*', 'name' => '1 étoile', 'category' => 'diver', 'discipline' => 'scuba']);
        $user = $this->memberWithCert($unmapped);

        $this->assertNull($user->certificationDepthLimit());
    }
}
