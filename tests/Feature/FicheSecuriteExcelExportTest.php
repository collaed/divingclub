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
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

/**
 * The fiche de sécurité is also offered as an .xlsx — used as an editable
 * working template for planned exercises or a multi-day trip, where the
 * read-only PDF isn't the right tool. See DiveGroupController::printFicheExcel().
 */
class FicheSecuriteExcelExportTest extends TestCase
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
            'restriction_nitrox_only' => true,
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

        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'autonomous', 'planned_depth' => 20, 'created_by' => $bureau->id]);
        DiveGroupMember::create(['dive_group_id' => $group->id, 'user_id' => $member->id, 'role' => 'diver']);

        return $event;
    }

    private function downloadedSheetArray(TestResponse $response): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'fiche').'.xlsx';
        file_put_contents($tmp, $response->streamedContent());
        $sheet = IOFactory::load($tmp)->getActiveSheet();
        unlink($tmp);

        return $sheet->toArray();
    }

    public function test_the_scuba_excel_export_lists_the_restricted_member(): void
    {
        $event = $this->eventWithGroup('dive');

        $response = $this->actingAs($this->bureauMaster())->get(route('events.dive-groups.print-excel', $event));

        $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $rows = $this->downloadedSheetArray($response);
        $flattened = implode(' | ', array_map(fn ($r) => implode(',', array_map(fn ($v) => (string) $v, $r)), $rows));

        $this->assertStringContainsString('Cted Resi', $flattened);
        $this->assertStringContainsString('Max 20 m', $flattened);
        $this->assertStringContainsString('Nitrox only', $flattened);
    }

    public function test_the_apnea_excel_export_renders_without_error(): void
    {
        $event = $this->eventWithGroup('apnea');

        $response = $this->actingAs($this->bureauMaster())->get(route('events.dive-groups.print-excel', $event));

        $response->assertOk();
        $rows = $this->downloadedSheetArray($response);
        $flattened = implode(' | ', array_map(fn ($r) => implode(',', array_map(fn ($v) => (string) $v, $r)), $rows));
        $this->assertStringContainsString('Cted Resi', $flattened);
    }

    public function test_a_plain_member_cannot_export_the_fiche(): void
    {
        $event = $this->eventWithGroup('dive');
        $plainMember = User::factory()->create(['status_id' => 1, 'email_verified_at' => now()]);
        $plainMember->assignRole('member');
        MemberDetail::factory()->create(['user_id' => $plainMember->id]);

        $this->actingAs($plainMember)->get(route('events.dive-groups.print-excel', $event))->assertForbidden();
    }
}
