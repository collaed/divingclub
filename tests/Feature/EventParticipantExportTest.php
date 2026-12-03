<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use App\Services\EventParticipantExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * The bureau's "Export to Excel" button on a social event's participant
 * list, covering both members (whose name/nationality/date of birth come
 * from their profile) and companions added by hand (no user account, only
 * the one name string typed in at registration — see NonMemberRegistrationTest).
 */
class EventParticipantExportTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function member(array $detail = []): User
    {
        $u = $this->createMemberUser();
        $u->detail->update($detail);

        return $u;
    }

    private function event(array $attrs = []): Event
    {
        return Event::create(array_merge([
            'title' => 'Juan-les-Pins', 'event_type' => 'social', 'event_date' => now()->addDays(7),
            'status' => 'scheduled', 'created_by' => $this->createBureauUser()->id,
        ], $attrs));
    }

    public function test_the_service_includes_a_members_profile_details(): void
    {
        $event = $this->event();
        $user = $this->member(['first_name' => 'Severin', 'last_name' => 'Papillon', 'nationality' => 'Luxembourgish', 'date_of_birth' => '1990-05-12']);
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $user->id, 'status' => 'confirmed']);

        $data = app(EventParticipantExportService::class)->build($event);

        $this->assertSame(['Name', 'First name', 'Nationality', 'Date of birth'], $data['headers']);
        $this->assertSame(['Papillon', 'Severin', 'Luxembourgish', '12/05/1990'], $data['rows'][0]);
    }

    public function test_the_service_lists_a_companion_with_only_their_name(): void
    {
        $event = $this->event();
        EventRegistration::create(['event_id' => $event->id, 'non_member_name' => 'Bruno Baumlen', 'status' => 'confirmed']);

        $data = app(EventParticipantExportService::class)->build($event);

        $this->assertSame(['Bruno Baumlen', '', '', ''], $data['rows'][0]);
    }

    public function test_the_service_leaves_blank_fields_blank_rather_than_guessing(): void
    {
        $event = $this->event();
        $user = $this->member(['first_name' => 'No', 'last_name' => 'Details', 'nationality' => null, 'date_of_birth' => null]);
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $user->id, 'status' => 'confirmed']);

        $data = app(EventParticipantExportService::class)->build($event);

        $this->assertSame(['Details', 'No', '', ''], $data['rows'][0]);
    }

    public function test_the_service_excludes_cancelled_and_waiting_registrations(): void
    {
        $event = $this->event();
        $confirmed = $this->member(['last_name' => 'Confirmed']);
        $waiting = $this->member(['last_name' => 'Waiting']);
        $cancelled = $this->member(['last_name' => 'Cancelled']);
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $confirmed->id, 'status' => 'confirmed']);
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $waiting->id, 'status' => 'waiting']);
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $cancelled->id, 'status' => 'cancelled']);

        $data = app(EventParticipantExportService::class)->build($event);

        $this->assertCount(1, $data['rows']);
        $this->assertSame('Confirmed', $data['rows'][0][0]);
    }

    public function test_bureau_can_download_the_export(): void
    {
        $event = $this->event();
        $user = $this->member();
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $user->id, 'status' => 'confirmed']);

        $response = $this->actingAs($this->createBureauUser())->get("/events/{$event->id}/participants/export");

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('content-type'));
    }

    public function test_regular_member_cannot_download_the_export(): void
    {
        $event = $this->event();

        $this->actingAs($this->member())->get("/events/{$event->id}/participants/export")->assertForbidden();
    }

    public function test_the_export_button_only_shows_on_social_events_to_the_bureau(): void
    {
        $socialEvent = $this->event();
        $user = $this->member();
        EventRegistration::create(['event_id' => $socialEvent->id, 'user_id' => $user->id, 'status' => 'confirmed']);
        $diveEvent = $this->event(['title' => 'Plongée', 'event_type' => 'dive']);
        EventRegistration::create(['event_id' => $diveEvent->id, 'user_id' => $this->member()->id, 'status' => 'confirmed']);

        $bureau = $this->createBureauUser();

        $this->actingAs($bureau)->get("/events/{$socialEvent->id}")->assertSee(__('Export to Excel'));
        $this->actingAs($bureau)->get("/events/{$diveEvent->id}")->assertDontSee(__('Export to Excel'));
        $this->actingAs($this->member())->get("/events/{$socialEvent->id}")->assertDontSee(__('Export to Excel'));
    }
}
