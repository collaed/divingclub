<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MemberDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * A special-care restriction (depth/dive-count limit, no apnea/nitrox) is
 * health data tied to the member's current medical certificate — it must
 * show on their event registration to bureau, instructors, and the member
 * themselves, and never to another member just browsing the same roster.
 */
class MedicalRestrictionVisibilityTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function memberWithRestriction(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Resi', 'last_name' => 'Cted']);
        $user->assignRole('member');

        Document::create([
            'user_id' => $user->id,
            'category' => 'medical',
            'file_path' => 'documents/'.$user->id.'/cert.pdf',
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
            'restriction_no_apnea' => true,
        ]);

        return $user;
    }

    private function registerConfirmed(Event $event, User $user): EventRegistration
    {
        return EventRegistration::create(['event_id' => $event->id, 'user_id' => $user->id, 'status' => 'confirmed']);
    }

    public function test_bureau_instructor_and_the_member_themselves_see_the_restriction_badge(): void
    {
        $event = Event::factory()->create(['event_type' => 'dive']);
        $restricted = $this->memberWithRestriction();
        $this->registerConfirmed($event, $restricted);

        $instructor = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::create(['user_id' => $instructor->id, 'first_name' => 'I', 'last_name' => 'Nstructor']);
        $instructor->assignRole('instructor');

        foreach ([$this->createBureauUser(), $instructor, $restricted] as $viewer) {
            $this->actingAs($viewer)->get(route('events.show', $event))
                ->assertOk()
                ->assertSee('Max 20 m', false)
                ->assertSee('No apnea');
        }
    }

    public function test_another_member_does_not_see_the_restriction_badge(): void
    {
        $event = Event::factory()->create(['event_type' => 'dive']);
        $restricted = $this->memberWithRestriction();
        $this->registerConfirmed($event, $restricted);

        $otherMember = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::create(['user_id' => $otherMember->id, 'first_name' => 'Other', 'last_name' => 'Member']);
        $otherMember->assignRole('member');
        $this->registerConfirmed($event, $otherMember);

        $this->actingAs($otherMember)->get(route('events.show', $event))
            ->assertOk()
            ->assertDontSee('Max 20 m', false)
            ->assertDontSee('No apnea');
    }
}
