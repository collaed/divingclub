<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\MemberDetail;
use App\Models\PaymentExpected;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Regression coverage for the CsvStreamer extraction — AuditLogController::
 * export(), DashboardController::exportCsv(), and MedicalExportController::
 * exportList() used to each hand-roll the same fopen/fputcsv/fclose
 * ceremony; this confirms the shared helper preserves each one's exact
 * output (including the medical export's semicolon delimiter and BOM).
 */
class CsvExportTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_audit_log_export_streams_a_csv_with_header_and_rows(): void
    {
        $bureau = $this->createBureauUser();
        AuditLog::create([
            'user_id' => $bureau->id, 'action' => 'test_action', 'model_type' => User::class,
            'model_id' => $bureau->id, 'ip_address' => '127.0.0.1', 'created_at' => now(),
        ]);

        $response = $this->actingAs($bureau)->get(route('admin.audit-logs.export'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();
        $this->assertStringContainsString('Time,User,Action,Model,"Model ID",IP,"Old Values","New Values"', $content);
        $this->assertStringContainsString('test_action', $content);
    }

    public function test_dashboard_export_members_streams_the_right_columns(): void
    {
        $bureau = $this->createBureauUser();
        $member = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::create(['user_id' => $member->id, 'first_name' => 'Jean', 'last_name' => 'Dupont']);
        $member->assignRole('member');

        $response = $this->actingAs($bureau)->get(route('admin.dashboard.export', ['type' => 'members']));

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('ID,"First Name","Last Name",Email,Status,Role,"Cert Level","Member Since"', $content);
        $this->assertStringContainsString('Dupont', $content);
    }

    public function test_dashboard_export_payments_streams_the_right_columns(): void
    {
        $bureau = $this->createBureauUser();
        $member = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::create(['user_id' => $member->id, 'first_name' => 'Jean', 'last_name' => 'Dupont']);
        PaymentExpected::create([
            'user_id' => $member->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 215, 'amount_paid' => 0, 'status' => 'pending', 'communication' => 'x',
        ]);

        $response = $this->actingAs($bureau)->get(route('admin.dashboard.export', ['type' => 'payments']));

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('ID,Member,Type,"Amount Due","Amount Paid",Status,Communication', $content);
        $this->assertStringContainsString('215', $content);
    }

    public function test_dashboard_export_with_an_unknown_type_returns_an_empty_body(): void
    {
        $bureau = $this->createBureauUser();

        $response = $this->actingAs($bureau)->get(route('admin.dashboard.export', ['type' => 'bogus']));

        $response->assertOk();
        $this->assertSame('', $response->getContent());
    }

    public function test_medical_export_uses_semicolons_and_a_byte_order_mark(): void
    {
        $bureau = $this->createBureauUser();
        $member = User::factory()->create(['email_verified_at' => now(), 'status_id' => 1]);
        MemberDetail::create(['user_id' => $member->id, 'first_name' => 'Jean', 'last_name' => 'Dupont']);
        $member->assignRole('member');

        $response = $this->actingAs($bureau)->get(route('admin.medical-export'));

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('"Date Demande";NOM;Prénom', $content);
        $this->assertStringContainsString('DUPONT;Jean', $content);
    }
}
