<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\PaymentExpected;
use App\Models\Season;
use App\Models\SeasonPattern;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class AnnualReportTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function paidDues(User $user, string $seasonYear): PaymentExpected
    {
        return PaymentExpected::create([
            'user_id' => $user->id, 'type' => 'membership', 'season_year' => $seasonYear,
            'amount_due' => 100, 'amount_paid' => 100,
            'communication' => 'CEP-'.$seasonYear.'-'.$user->id, 'components' => ['membership' => 100],
            'status' => 'paid',
        ]);
    }

    public function test_active_members_count_only_paid_membership_dues_for_the_season_not_event_payments(): void
    {
        $bureau = $this->createBureauUser();
        $member = User::factory()->create();
        $this->paidDues($member, '2026');

        $otherMember = User::factory()->create();
        PaymentExpected::create([
            'user_id' => $otherMember->id, 'type' => 'event', 'season_year' => '2026',
            'amount_due' => 50, 'amount_paid' => 50, 'communication' => 'EVT-2026', 'components' => [],
            'status' => 'paid',
        ]);

        $response = $this->actingAs($bureau)->get(route('admin.annual-report', ['year' => 2026]));

        $response->assertOk();
        $response->assertViewHas('activeMembers', fn ($activeMembers) => $activeMembers['current_count'] === 1);
        $response->assertViewHas('finance', fn ($finance) => (float) $finance['revenue'] === 100.0);
    }

    public function test_active_members_shown_for_both_the_closed_and_the_in_progress_season(): void
    {
        $bureau = $this->createBureauUser();
        $this->paidDues(User::factory()->create(), '2026');
        $this->paidDues(User::factory()->create(), '2027');
        $this->paidDues(User::factory()->create(), '2027');

        $response = $this->actingAs($bureau)->get(route('admin.annual-report', ['year' => 2026]));

        $response->assertViewHas('activeMembers', function ($activeMembers) {
            return $activeMembers['current_year'] === 2026
                && $activeMembers['current_count'] === 1
                && $activeMembers['next_year'] === 2027
                && $activeMembers['next_count'] === 2;
        });
    }

    public function test_event_attendance_excludes_routine_training_types_whether_or_not_pattern_linked(): void
    {
        $bureau = $this->createBureauUser();
        $pattern = SeasonPattern::create(['season_id' => Season::factory()->create()->id, 'day_of_week' => 2, 'event_type' => 'pool', 'title' => 'Merl', 'start_time' => '19:00', 'end_time' => '20:00']);

        $oneOff = Event::factory()->create(['event_date' => '2026-06-10', 'event_type' => 'dive', 'title' => 'Wreck dive']);
        EventRegistration::factory()->count(3)->create(['event_id' => $oneOff->id]);

        // Pattern-generated AND manually-entered routine sessions must both be excluded —
        // in practice most weekly training is entered as plain Event rows, not via a pattern.
        $patternLinked = Event::factory()->create(['event_date' => '2026-06-11', 'event_type' => 'pool', 'season_pattern_id' => $pattern->id]);
        $manuallyEnteredTheory = Event::factory()->create(['event_date' => '2026-06-12', 'event_type' => 'theory']);
        EventRegistration::factory()->create(['event_id' => $patternLinked->id]);

        $response = $this->actingAs($bureau)->get(route('admin.annual-report', ['year' => 2026]));

        $response->assertViewHas('eventAttendance', function ($eventAttendance) use ($oneOff, $patternLinked, $manuallyEnteredTheory) {
            $ids = $eventAttendance->pluck('id');

            return $ids->contains($oneOff->id)
                && ! $ids->contains($patternLinked->id)
                && ! $ids->contains($manuallyEnteredTheory->id);
        });
    }

    public function test_events_by_month_and_type_counts_recurring_events_too(): void
    {
        $bureau = $this->createBureauUser();
        $pattern = SeasonPattern::create(['season_id' => Season::factory()->create()->id, 'day_of_week' => 2, 'event_type' => 'pool', 'title' => 'Merl', 'start_time' => '19:00', 'end_time' => '20:00']);
        Event::factory()->create(['event_date' => '2026-03-04', 'event_type' => 'pool', 'season_pattern_id' => $pattern->id]);
        Event::factory()->create(['event_date' => '2026-03-11', 'event_type' => 'social']);

        $response = $this->actingAs($bureau)->get(route('admin.annual-report', ['year' => 2026]));

        $response->assertViewHas('eventsByMonthAndType', function ($eventsByMonthAndType) {
            $march = $eventsByMonthAndType->get(2); // 0-indexed collection, March = month 3 = index 2

            return $march['counts']['pool'] === 1 && $march['counts']['social'] === 1 && $march['total'] === 2;
        });
    }
}
