<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DiveGroup;
use App\Models\DiveGroupMember;
use App\Models\Document;
use App\Models\Event;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

/**
 * The printable fiche de sécurité (scuba and apnea variants) renders each
 * attendee's special-care restrictions in the Observations column — a
 * smoke test that the Blade changes don't break PDF generation for a
 * restricted member, since dompdf errors don't surface the same way a
 * normal HTTP 500 would.
 */
class FicheSecuriteRestrictionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::upsert([['id' => 2, 'name' => 'Member', 'slug' => 'member']], ['id']);
        MemberStatus::upsert([['id' => 1, 'name' => 'Active', 'slug' => 'active']], ['id']);
        foreach (['member', 'bureau_master'] as $r) {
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

    private function restrictedMember(): User
    {
        $u = User::factory()->create(['status_id' => 1, 'email_verified_at' => now()]);
        $u->assignRole('member');
        MemberDetail::factory()->create(['user_id' => $u->id, 'first_name' => 'Resi', 'last_name' => 'Cted']);

        Document::create([
            'user_id' => $u->id,
            'category' => 'medical',
            'file_path' => 'documents/'.$u->id.'/cert.pdf',
            'original_filename' => 'cert.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'date_established' => now()->subDay(),
            'expiry_date' => now()->addYear(),
            'is_current' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'is_compliant' => true,
            'restriction_depth_limit_m' => 20,
            'restriction_dives_per_day' => 2,
            'restriction_no_apnea' => true,
            'restriction_nitrox_only' => true,
            'restriction_notes' => 'Buddy must carry a spare mask.',
        ]);

        return $u;
    }

    private function eventWithGroup(string $eventType): Event
    {
        $bureau = $this->bureauMaster();
        $member = $this->restrictedMember();

        $event = Event::create([
            'title' => 'Sortie test', 'event_type' => $eventType, 'event_date' => now()->addWeek(),
            'status' => 'scheduled', 'created_by' => $bureau->id,
        ]);

        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'autonomous', 'created_by' => $bureau->id]);
        DiveGroupMember::create(['dive_group_id' => $group->id, 'user_id' => $member->id, 'role' => 'diver']);

        return $event;
    }

    public function test_the_scuba_fiche_renders_for_a_restricted_member(): void
    {
        $event = $this->eventWithGroup('dive');

        $this->actingAs($this->bureauMaster())
            ->get(route('events.dive-groups.print', $event))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_the_apnea_fiche_renders_for_a_restricted_member(): void
    {
        $event = $this->eventWithGroup('apnea');

        $this->actingAs($this->bureauMaster())
            ->get(route('events.dive-groups.print', $event))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
