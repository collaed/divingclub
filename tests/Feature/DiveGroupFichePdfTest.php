<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CertificationLevel;
use App\Models\DiveGroup;
use App\Models\DiveGroupMember;
use App\Models\Event;
use App\Models\Federation;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

/**
 * The fiche de sécurité PDF must render a structurally different layout for
 * apnea events than for scuba ones (see the two official FFESSM templates
 * this was built from), and must not silently drop palanquées beyond the
 * first sheet. Assertions render the underlying Blade views directly rather
 * than decoding the generated PDF binary (Dompdf compresses content
 * streams, so text isn't a reliable substring of the bytes) — this still
 * exercises the real chunking/derivation logic in both templates.
 */
class DiveGroupFichePdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::upsert([['id' => 2, 'name' => 'Member', 'slug' => 'member']], ['id']);
        MemberStatus::upsert([['id' => 1, 'name' => 'Active', 'slug' => 'active']], ['id']);
        foreach (['member', 'instructor', 'instructor_apnea', 'bureau_master', 'assistant'] as $r) {
            SpatieRole::findOrCreate($r, 'web');
        }
    }

    private function bureauMaster(): User
    {
        $u = User::factory()->create(['status_id' => 1, 'email_verified_at' => now()]);
        $u->assignRole('bureau_master');
        MemberDetail::factory()->create(['user_id' => $u->id]);

        return $u;
    }

    private function diver(string $firstName, string $lastName): User
    {
        $u = User::factory()->create(['status_id' => 1, 'email_verified_at' => now()]);
        MemberDetail::factory()->create(['user_id' => $u->id, 'first_name' => $firstName, 'last_name' => $lastName]);

        $federation = Federation::firstOrCreate(['acronym' => 'FFESSM'], ['full_name' => 'FFESSM', 'visibility' => 'active']);
        $cert = CertificationLevel::firstOrCreate(
            ['federation_id' => $federation->id, 'code' => 'N1'],
            ['name' => 'Niveau 1', 'category' => 'diver', 'discipline' => 'scuba', 'rank' => 20],
        );
        $u->certificationLevels()->attach($cert->id, ['is_primary' => true, 'display_priority' => 1]);

        return $u;
    }

    private function event(string $type, int $createdBy): Event
    {
        return Event::create([
            'title' => 'Sortie test', 'event_type' => $type, 'event_date' => now()->addWeek(),
            'status' => 'scheduled', 'created_by' => $createdBy,
        ]);
    }

    private function group(Event $event, string $name, array $memberLastNames, string $diveMode = 'supervised'): DiveGroup
    {
        $group = DiveGroup::create([
            'event_id' => $event->id, 'name' => $name, 'dive_mode' => $diveMode, 'planned_depth' => 20, 'created_by' => $event->created_by,
        ]);

        foreach ($memberLastNames as $i => $lastName) {
            $user = $this->diver('Test', $lastName);
            DiveGroupMember::create([
                'dive_group_id' => $group->id, 'user_id' => $user->id, 'role' => $i === 0 ? 'leader' : 'diver',
            ]);
        }

        return $group;
    }

    public function test_printing_a_scuba_event_returns_a_pdf_download(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event('dive', $bureau->id);
        $this->group($event, 'Palanquée 1', ['Dupont', 'Martin']);

        $response = $this->actingAs($bureau)->get("/events/{$event->id}/dive-groups/print");

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_printing_an_apnea_event_returns_a_pdf_download(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event('apnea', $bureau->id);
        $this->group($event, 'Palanquée 1', ['Dupont']);

        $response = $this->actingAs($bureau)->get("/events/{$event->id}/dive-groups/print");

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_the_scuba_fiche_shows_the_enseignement_exploration_column_and_no_apnea_badge(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event('dive', $bureau->id);
        $this->group($event, 'Palanquée 1', ['Dupont', 'Martin'], diveMode: 'training');
        $event->refresh();

        $html = View::make('events.fiche-securite-pdf', ['event' => $event])->render();

        $this->assertStringContainsString('Dupont', $html);
        $this->assertStringContainsString('Enseignement', $html);
        $this->assertStringNotContainsString('APNÉE', $html);
    }

    public function test_the_apnea_fiche_shows_the_apnea_badge_and_prof_max_column_without_gas_mix(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event('apnea', $bureau->id);
        $this->group($event, 'Palanquée 1', ['Dupont', 'Martin', 'Durand']);
        $event->refresh();

        $html = View::make('events.fiche-securite-apnee-pdf', ['event' => $event])->render();

        $this->assertStringContainsString('APNÉE', $html);
        $this->assertStringContainsString('Prof. Max', $html);
        $this->assertStringContainsString('Dupont', $html);
        $this->assertStringNotContainsString('Nitrox', $html);
    }

    public function test_more_than_six_scuba_groups_are_paginated_not_dropped(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event('dive', $bureau->id);
        for ($i = 1; $i <= 7; $i++) {
            $this->group($event, "Palanquée {$i}", ["Nom{$i}"]);
        }
        $event->refresh();

        $html = View::make('events.fiche-securite-pdf', ['event' => $event])->render();

        for ($i = 1; $i <= 7; $i++) {
            $this->assertStringContainsString("Nom{$i}", $html);
        }
        $this->assertStringContainsString('1 / 2', $html);
        $this->assertStringContainsString('2 / 2', $html);
    }
}
