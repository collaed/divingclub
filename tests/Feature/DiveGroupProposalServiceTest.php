<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CertificationLevel;
use App\Models\DiveGroupRule;
use App\Models\Document;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Federation;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\DiveGroupProposalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Auto-proposing groups must share beginners across every available
 * instructor instead of piling them all onto the first (strongest) one —
 * the original diver-by-leader-in-order loop filled the top leader's group
 * to capacity before any other leader got a turn.
 */
class DiveGroupProposalServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::upsert([['id' => 2, 'name' => 'Member', 'slug' => 'member']], ['id']);
        MemberStatus::upsert([['id' => 1, 'name' => 'Active', 'slug' => 'active']], ['id']);

        DiveGroupRule::create([
            'name' => 'Instructor supervises any diver', 'scope' => 'global', 'diver_condition' => 'any',
            'dive_mode' => 'supervised', 'min_leader_rank' => 70, 'leader_category' => 'instructor',
            'max_depth' => 40, 'max_group_size' => 4, 'is_active' => true,
        ]);
    }

    private function user(string $lastName, string $category, int $rank): User
    {
        $u = User::factory()->create(['status_id' => 1, 'email_verified_at' => now()]);
        MemberDetail::factory()->create(['user_id' => $u->id, 'first_name' => 'Test', 'last_name' => $lastName]);

        $federation = Federation::firstOrCreate(['acronym' => 'FFESSM'], ['full_name' => 'FFESSM', 'visibility' => 'active']);
        $cert = CertificationLevel::create([
            'federation_id' => $federation->id, 'code' => $category.'-'.$rank.'-'.$lastName, 'name' => $category,
            'category' => $category, 'discipline' => 'scuba', 'rank' => $rank,
        ]);
        $u->certificationLevels()->attach($cert->id, ['is_primary' => true, 'display_priority' => 1]);

        return $u;
    }

    public function test_beginners_are_shared_across_available_instructors_instead_of_piling_onto_one(): void
    {
        $event = Event::create(['title' => 'Sortie test', 'event_type' => 'dive', 'event_date' => now()->addWeek(), 'status' => 'scheduled', 'created_by' => $this->user('Organizer', 'diver', 20)->id]);

        $instructorA = $this->user('InstructorA', 'instructor', 150);
        $instructorB = $this->user('InstructorB', 'instructor', 150);
        $beginners = [
            $this->user('Beginner1', 'diver', 0),
            $this->user('Beginner2', 'diver', 0),
            $this->user('Beginner3', 'diver', 0),
        ];

        foreach ([$instructorA, $instructorB, ...$beginners] as $u) {
            EventRegistration::create(['event_id' => $event->id, 'user_id' => $u->id, 'status' => 'confirmed']);
        }

        $proposal = app(DiveGroupProposalService::class)->propose($event, 40);

        $this->assertCount(2, $proposal['groups'], 'both instructors should lead a group');
        $this->assertEmpty($proposal['unassigned']);

        $diverCounts = array_map(fn ($g) => count($g['members']), $proposal['groups']);
        sort($diverCounts);
        $this->assertSame([1, 2], $diverCounts, 'the 3 beginners should split 2/1 across the two instructors, not 3/0');
    }

    public function test_a_single_instructor_still_gets_all_eligible_beginners(): void
    {
        $event = Event::create(['title' => 'Sortie test', 'event_type' => 'dive', 'event_date' => now()->addWeek(), 'status' => 'scheduled', 'created_by' => $this->user('Organizer', 'diver', 20)->id]);

        $instructor = $this->user('SoloInstructor', 'instructor', 150);
        $beginners = [
            $this->user('Beginner1', 'diver', 0),
            $this->user('Beginner2', 'diver', 0),
        ];

        foreach ([$instructor, ...$beginners] as $u) {
            EventRegistration::create(['event_id' => $event->id, 'user_id' => $u->id, 'status' => 'confirmed']);
        }

        $proposal = app(DiveGroupProposalService::class)->propose($event, 40);

        $this->assertCount(1, $proposal['groups']);
        $this->assertCount(2, $proposal['groups'][0]['members']);
    }

    /**
     * The rule allows 40m, but a diver's medical certificate caps them at
     * 20m — the whole group dives together, so the proposed depth must
     * respect the most restrictive member, not just the rule.
     */
    public function test_proposed_depth_is_capped_by_a_divers_medical_restriction(): void
    {
        $event = Event::create(['title' => 'Sortie test', 'event_type' => 'dive', 'event_date' => now()->addWeek(), 'status' => 'scheduled', 'created_by' => $this->user('Organizer', 'diver', 20)->id]);

        $instructor = $this->user('Instructor', 'instructor', 150);
        $restricted = $this->user('Restricted', 'diver', 0);

        Document::create([
            'user_id' => $restricted->id, 'category' => 'medical', 'file_path' => 'documents/'.$restricted->id.'/cert.pdf',
            'original_filename' => 'cert.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1024,
            'date_established' => now()->subDay(), 'expiry_date' => now()->addYear(), 'is_current' => true,
            'is_verified' => true, 'verified_at' => now(), 'is_compliant' => true, 'restriction_depth_limit_m' => 20,
        ]);

        foreach ([$instructor, $restricted] as $u) {
            EventRegistration::create(['event_id' => $event->id, 'user_id' => $u->id, 'status' => 'confirmed']);
        }

        $proposal = app(DiveGroupProposalService::class)->propose($event, 40);

        $this->assertCount(1, $proposal['groups']);
        $this->assertSame(20, $proposal['groups'][0]['planned_depth']);
    }
}
