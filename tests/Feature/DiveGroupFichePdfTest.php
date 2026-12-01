<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CertificationLevel;
use App\Models\DiveGroup;
use App\Models\DiveGroupMember;
use App\Models\Document;
use App\Models\Event;
use App\Models\Federation;
use App\Models\MemberDetail;
use App\Models\MemberLicence;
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

    public function test_the_scuba_fiche_lists_every_certification_and_licence_a_diver_holds(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event('dive', $bureau->id);
        $group = $this->group($event, 'Palanquée 1', ['Dupont']);
        $diver = $group->members->first()->user;

        $ffessm = Federation::firstOrCreate(['acronym' => 'FFESSM'], ['full_name' => 'FFESSM', 'visibility' => 'active']);
        $cmas = Federation::firstOrCreate(['acronym' => 'CMAS'], ['full_name' => 'CMAS', 'visibility' => 'active']);
        $n2 = CertificationLevel::firstOrCreate(['federation_id' => $ffessm->id, 'code' => 'N2'], ['name' => 'Niveau 2', 'category' => 'diver', 'discipline' => 'scuba', 'rank' => 30]);
        $a1 = CertificationLevel::firstOrCreate(['federation_id' => $cmas->id, 'code' => 'A1'], ['name' => 'Apnée 1', 'category' => 'diver', 'discipline' => 'freediving', 'rank' => 10]);
        $diver->certificationLevels()->attach([$n2->id => ['is_primary' => true], $a1->id => ['is_primary_freediving' => true]]);
        MemberLicence::create(['user_id' => $diver->id, 'federation_id' => $ffessm->id, 'licence_number' => 'FF-123']);
        MemberLicence::create(['user_id' => $diver->id, 'federation_id' => $cmas->id, 'licence_number' => 'CM-456']);
        Document::create([
            'user_id' => $diver->id, 'category' => 'medical', 'file_path' => 'x', 'original_filename' => 'x.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => 1, 'date_established' => '2026-03-15', 'expiry_date' => now()->addYear(), 'is_current' => true,
        ]);
        $event->refresh();

        $html = View::make('events.fiche-securite-pdf', ['event' => $event])->render();

        $this->assertStringContainsString('N2', $html);
        $this->assertStringContainsString('A1', $html);
        $this->assertStringContainsString('FF-123 (FFESSM)', $html);
        $this->assertStringContainsString('CM-456 (CMAS)', $html);
        $this->assertStringContainsString('15/03/2026', $html);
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

    /**
     * Every row's rowspan-carried-over cells plus its own colspans must sum
     * to the header's column count — a mismatch (the "dive params" sub-row
     * once used colspan="13" instead of 12, one short of the 3 columns
     * rowspan'd over it from above) throws every row below it visually out
     * of alignment, since Dompdf normalizes column widths across the whole
     * table rather than per row.
     */
    public function test_every_table_row_adds_up_to_the_headers_column_count(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event('dive', $bureau->id);
        $this->group($event, 'Palanquée 1', ['Dupont', 'Martin']);
        $this->group($event, 'Palanquée 2', ['Durand', 'Petit', 'Robert']);
        $event->refresh();

        $html = View::make('events.fiche-securite-pdf', ['event' => $event])->render();

        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        $table = null;
        foreach ($dom->getElementsByTagName('table') as $candidate) {
            if ($candidate->getElementsByTagName('th')->length > 0) {
                $table = $candidate;
                break;
            }
        }
        $this->assertNotNull($table, 'could not find the palanquée table (the one with <th> headers)');
        $rows = $table->getElementsByTagName('tr');

        $headerCount = $rows->item(0)->getElementsByTagName('th')->length;
        $this->assertGreaterThan(0, $headerCount);

        $openRowspans = []; // rows remaining for each rowspan carried over from an earlier row
        for ($r = 1; $r < $rows->length; $r++) {
            $cells = $rows->item($r)->getElementsByTagName('td');

            // Columns already claimed by a rowspan from an earlier row
            $consumed = count($openRowspans);

            // This row's own cells
            $newSpans = [];
            foreach ($cells as $cell) {
                $consumed += (int) ($cell->getAttribute('colspan') ?: 1);
                $span = (int) ($cell->getAttribute('rowspan') ?: 1);
                if ($span > 1) {
                    $newSpans[] = $span - 1; // rows remaining AFTER this one
                }
            }

            $this->assertSame($headerCount, $consumed, "row {$r} does not add up to {$headerCount} columns");

            // Age the carried-over spans and bring in this row's new ones for the next iteration
            $openRowspans = array_merge(
                array_filter(array_map(fn ($n) => $n - 1, $openRowspans), fn ($n) => $n > 0),
                $newSpans
            );
        }
    }

    public function test_the_signature_line_is_prefilled_from_the_events_instructor_and_responsible(): void
    {
        $bureau = $this->bureauMaster();
        $instructor = $this->diver('Keran', 'Chaussard');
        $surfaceResponsible = $this->diver('Ana', 'Surface');
        $event = Event::create([
            'title' => 'Sortie test', 'event_type' => 'dive', 'event_date' => now()->addWeek(), 'event_time' => '19:30:00',
            'status' => 'scheduled', 'created_by' => $bureau->id, 'instructor_id' => $instructor->id, 'responsible_id' => $surfaceResponsible->id,
        ]);
        $this->group($event, 'Palanquée 1', ['Dupont']);
        $event->refresh();

        $html = View::make('events.fiche-securite-pdf', ['event' => $event])->render();

        $this->assertStringContainsString('Directeur de plongée: Keran Chaussard', $html);
        $this->assertStringContainsString('Responsable sécurité surface: Ana Surface', $html);
        $this->assertStringContainsString('Date & heure de début: '.$event->event_date->format('d/m/Y').' — 19:30', $html);
    }
}
