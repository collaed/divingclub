<?php

namespace Tests\Unit;

use App\Http\Controllers\CalendarFeedController;
use Carbon\Carbon;
use ReflectionMethod;
use Tests\TestCase;

#[Group('p2')]
class CalendarFeedHelperTest extends TestCase
{
    private CalendarFeedController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = new CalendarFeedController;
    }

    // --- escape ---

    public function test_escape_newlines(): void
    {
        $this->assertSame('line1\\nline2', $this->invokeEscape("line1\nline2"));
    }

    public function test_escape_commas(): void
    {
        $this->assertSame('hello\\, world', $this->invokeEscape('hello, world'));
    }

    public function test_escape_semicolons(): void
    {
        $this->assertSame('a\\;b', $this->invokeEscape('a;b'));
    }

    public function test_escape_combined(): void
    {
        $this->assertSame('a\\, b\\; c\\nd', $this->invokeEscape("a, b; c\nd"));
    }

    // --- formatDtLine ---

    public function test_format_dt_line_with_time_converts_club_local_to_utc(): void
    {
        // 14:30 Europe/Luxembourg in June (CEST, UTC+2) is 12:30 UTC.
        $date = Carbon::parse('2026-06-15');
        $result = $this->invokeFormatDtLine('DTSTART', $date, '14:30');

        $this->assertSame('DTSTART:20260615T123000Z', $result);
    }

    public function test_format_dt_line_with_time_converts_winter_club_local_to_utc(): void
    {
        // 09:00 Europe/Luxembourg in December (CET, UTC+1) is 08:00 UTC.
        $result = $this->invokeFormatDtLine('DTEND', '2026-12-25', '09:00');

        $this->assertSame('DTEND:20261225T080000Z', $result);
    }

    public function test_format_dt_line_without_time_is_an_all_day_date_value(): void
    {
        $date = Carbon::parse('2026-06-15');
        $result = $this->invokeFormatDtLine('DTSTART', $date, null);

        $this->assertSame('DTSTART;VALUE=DATE:20260615', $result);
    }

    // --- fold ---

    public function test_fold_leaves_short_lines_untouched(): void
    {
        $this->assertSame('SUMMARY:Short title', $this->invokeFold('SUMMARY:Short title'));
    }

    public function test_fold_breaks_long_lines_at_75_octets_with_leading_space_continuation(): void
    {
        $line = 'DESCRIPTION:'.str_repeat('a', 100);
        $folded = $this->invokeFold($line);
        $parts = explode("\r\n", $folded);

        $this->assertSame($line, str_replace("\r\n ", '', $folded));
        foreach ($parts as $i => $part) {
            $this->assertLessThanOrEqual(75, strlen($part));
            if ($i > 0) {
                $this->assertStringStartsWith(' ', $part);
            }
        }
    }

    public function test_fold_does_not_split_a_multibyte_utf8_character(): void
    {
        $line = 'DESCRIPTION:'.str_repeat('é', 60); // 'é' is 2 bytes in UTF-8
        $folded = $this->invokeFold($line);

        $this->assertSame($line, str_replace("\r\n ", '', $folded));
        foreach (explode("\r\n", $folded) as $part) {
            $this->assertSame($part, mb_convert_encoding($part, 'UTF-8', 'UTF-8'));
        }
    }

    // --- Helpers ---

    private function invokeEscape(string $text): string
    {
        $method = new ReflectionMethod(CalendarFeedController::class, 'escape');

        return $method->invoke($this->controller, $text);
    }

    private function invokeFormatDtLine(string $property, mixed $date, ?string $time): string
    {
        $method = new ReflectionMethod(CalendarFeedController::class, 'formatDtLine');

        return $method->invoke($this->controller, $property, $date, $time);
    }

    private function invokeFold(string $line): string
    {
        $method = new ReflectionMethod(CalendarFeedController::class, 'fold');

        return $method->invoke($this->controller, $line);
    }
}
