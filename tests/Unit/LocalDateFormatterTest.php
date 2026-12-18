<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Helpers\LocalDateFormatter;
use Carbon\Carbon;
use Tests\TestCase;

class LocalDateFormatterTest extends TestCase
{
    public function test_a_utc_timestamp_is_rendered_in_winter_club_local_time(): void
    {
        // 2026-01-15 10:00 UTC is 11:00 in Luxembourg during winter (CET, UTC+1).
        $utc = Carbon::create(2026, 1, 15, 10, 0, 0, 'UTC');

        $this->assertSame('15/01/2026 11:00', LocalDateFormatter::format($utc));
    }

    public function test_a_utc_timestamp_is_rendered_in_summer_club_local_time(): void
    {
        // 2026-07-15 10:00 UTC is 12:00 in Luxembourg during summer (CEST, UTC+2).
        $utc = Carbon::create(2026, 7, 15, 10, 0, 0, 'UTC');

        $this->assertSame('15/07/2026 12:00', LocalDateFormatter::format($utc));
    }

    public function test_a_custom_format_is_honored(): void
    {
        $utc = Carbon::create(2026, 1, 15, 10, 0, 0, 'UTC');

        $this->assertSame('2026-01-15 11:00:00', LocalDateFormatter::format($utc, 'Y-m-d H:i:s'));
    }

    public function test_a_raw_date_string_is_parsed_and_converted(): void
    {
        $this->assertSame('15/01/2026 11:00', LocalDateFormatter::format('2026-01-15 10:00:00'));
    }

    public function test_null_and_empty_render_as_an_empty_string(): void
    {
        $this->assertSame('', LocalDateFormatter::format(null));
        $this->assertSame('', LocalDateFormatter::format(''));
    }

    public function test_the_original_instance_is_not_mutated(): void
    {
        $utc = Carbon::create(2026, 1, 15, 10, 0, 0, 'UTC');

        LocalDateFormatter::format($utc);

        $this->assertSame('UTC', $utc->getTimezone()->getName());
    }
}
