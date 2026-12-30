<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_feed_only_includes_events_within_3_months_back_and_4_months_ahead(): void
    {
        $tooOld = Event::factory()->create(['title' => 'Too old event', 'event_date' => now()->subMonths(5)]);
        $recentlyPast = Event::factory()->create(['title' => 'Recently past event', 'event_date' => now()->subMonths(2)]);
        $upcoming = Event::factory()->create(['title' => 'Upcoming event', 'event_date' => now()->addMonths(2)]);
        $tooFar = Event::factory()->create(['title' => 'Too far event', 'event_date' => now()->addMonths(5)]);

        $response = $this->get('/calendar.ics');

        $response->assertOk();
        $response->assertSee('UID:event-'.$recentlyPast->id.'@', false);
        $response->assertSee('UID:event-'.$upcoming->id.'@', false);
        $response->assertDontSee('UID:event-'.$tooOld->id.'@', false);
        $response->assertDontSee('UID:event-'.$tooFar->id.'@', false);
    }

    public function test_feed_excludes_cancelled_events(): void
    {
        $cancelled = Event::factory()->cancelled()->create(['title' => 'Cancelled event', 'event_date' => now()->addMonth()]);

        $response = $this->get('/calendar.ics');

        $response->assertOk();
        $response->assertDontSee('UID:event-'.$cancelled->id.'@', false);
    }
}
