<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CertificationLevel;
use App\Models\Federation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * A member with only one cert in a track shouldn't need to click "Set" just
 * to show up under that level — primaryCertification()/
 * primaryFreedivingCertification() fall back to "the only one" when nobody
 * has starred anything yet.
 */
class CertificationStarFallbackTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    private Federation $fed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->fed = Federation::create(['acronym' => 'FFESSM', 'full_name' => 'FFESSM', 'visibility' => 'active']);
    }

    public function test_falls_back_to_the_only_scuba_cert_when_none_is_starred(): void
    {
        $user = User::factory()->create();
        $n1 = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'N1', 'name' => 'Niveau 1', 'category' => 'diver', 'rank' => 20]);
        $user->certificationLevels()->attach($n1->id, ['display_priority' => 0]);

        $this->assertSame($n1->id, $user->primaryCertification()?->id);
    }

    public function test_does_not_fall_back_when_multiple_unstarred_scuba_certs_exist(): void
    {
        $user = User::factory()->create();
        $n1 = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'N1', 'name' => 'Niveau 1', 'category' => 'diver', 'rank' => 20]);
        $n2 = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'N2', 'name' => 'Niveau 2', 'category' => 'diver', 'rank' => 40]);
        $user->certificationLevels()->attach([$n1->id => ['display_priority' => 0], $n2->id => ['display_priority' => 0]]);

        $this->assertNull($user->primaryCertification());
    }

    public function test_an_explicit_star_always_wins_over_the_fallback(): void
    {
        $user = User::factory()->create();
        $n1 = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'N1', 'name' => 'Niveau 1', 'category' => 'diver', 'rank' => 20]);
        $user->certificationLevels()->attach($n1->id, ['display_priority' => 0, 'is_primary' => true]);

        $this->assertSame($n1->id, $user->primaryCertification()?->id);
    }

    public function test_falls_back_to_the_only_freediving_cert_when_none_is_starred(): void
    {
        $user = User::factory()->create();
        $atp = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'ATP', 'name' => 'Pass Apnéiste', 'category' => 'diver', 'discipline' => 'freediving', 'rank' => 4]);
        $user->certificationLevels()->attach($atp->id, ['display_priority' => 0]);

        $this->assertSame($atp->id, $user->primaryFreedivingCertification()?->id);
        // A member's single freediving cert has no bearing on the scuba star.
        $this->assertNull($user->primaryCertification());
    }

    public function test_a_specialty_only_member_has_no_scuba_fallback(): void
    {
        $user = User::factory()->create();
        $nitrox = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'NITROX', 'name' => 'Nitrox', 'category' => 'specialty', 'rank' => 200]);
        $user->certificationLevels()->attach($nitrox->id, ['display_priority' => 0]);

        $this->assertNull($user->primaryCertification());
    }

    /**
     * Two certs can share the same numeric rank (e.g. FFESSM N3 and CMAS 3
     * étoiles, both rank 60) — sortByDesc('rank') alone has no stable
     * tiebreaker for that, so which one showed was arbitrary and could
     * disagree with the member's own starred choice. bestCertification()
     * must always prefer the star regardless of the tie.
     */
    public function test_best_certification_prefers_the_star_even_when_another_cert_ties_its_rank(): void
    {
        $cmas = Federation::create(['acronym' => 'CMAS', 'full_name' => 'CMAS', 'visibility' => 'active']);
        $user = User::factory()->create();
        $n3 = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'N3', 'name' => 'Niveau 3', 'category' => 'diver', 'rank' => 60]);
        $threeStar = CertificationLevel::create(['federation_id' => $cmas->id, 'code' => '3S', 'name' => '3 étoiles', 'category' => 'diver', 'rank' => 60]);
        // Attach the tied, unstarred cert first so a naive rank sort's
        // stable tiebreak would favor it over the starred one below.
        $user->certificationLevels()->attach($threeStar->id, ['display_priority' => 0]);
        $user->certificationLevels()->attach($n3->id, ['display_priority' => 0, 'is_primary' => true]);

        $this->assertSame($n3->id, $user->bestCertification()?->id);
    }

    public function test_best_certification_falls_back_to_the_highest_rank_when_nothing_is_starred(): void
    {
        $user = User::factory()->create();
        $n1 = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'N1', 'name' => 'Niveau 1', 'category' => 'diver', 'rank' => 20]);
        $n2 = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'N2', 'name' => 'Niveau 2', 'category' => 'diver', 'rank' => 40]);
        $user->certificationLevels()->attach([$n1->id => ['display_priority' => 0], $n2->id => ['display_priority' => 0]]);

        $this->assertSame($n2->id, $user->bestCertification()?->id);
    }

    /**
     * Caught live: a scuba dive's group planner showed a member's apnea
     * level instead of their starred scuba cert, because bestCertification()
     * picked whichever starred cert (scuba or freediving) came first in the
     * relation, with no regard for which discipline the caller actually
     * needed. A discipline filter fixes it regardless of attach order.
     */
    public function test_best_certification_with_a_discipline_ignores_a_star_on_the_other_discipline(): void
    {
        $user = User::factory()->create();
        $apnea = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'ATP', 'name' => 'Pass Apnéiste', 'category' => 'diver', 'discipline' => 'freediving', 'rank' => 200]);
        $scuba = CertificationLevel::create(['federation_id' => $this->fed->id, 'code' => 'N1', 'name' => 'Niveau 1', 'category' => 'diver', 'discipline' => 'scuba', 'rank' => 20]);
        // Attach the higher-ranked, starred freediving cert FIRST so a
        // discipline-blind lookup would pick it over the scuba one.
        $user->certificationLevels()->attach($apnea->id, ['display_priority' => 0, 'is_primary_freediving' => true]);
        $user->certificationLevels()->attach($scuba->id, ['display_priority' => 0, 'is_primary' => true]);

        $this->assertSame($scuba->id, $user->bestCertification('scuba')?->id);
        $this->assertSame($apnea->id, $user->bestCertification('freediving')?->id);
    }
}
