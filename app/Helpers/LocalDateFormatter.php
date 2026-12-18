<?php

declare(strict_types=1);

namespace App\Helpers;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class LocalDateFormatter
{
    /**
     * Render a timestamp in the club's own timezone (config('club.timezone'),
     * DST-aware) instead of whatever timezone it's already carrying — used
     * via the @localdate directive instead of each view calling ->format()
     * directly on a Carbon instance, which renders in app.timezone (UTC, as
     * stored) and is off by the current UTC offset (1h in winter, 2h in
     * summer).
     */
    public static function format(CarbonInterface|string|null $datetime, string $format = 'd/m/Y H:i'): string
    {
        if ($datetime === null || $datetime === '') {
            return '';
        }

        $carbon = $datetime instanceof CarbonInterface ? $datetime : Carbon::parse($datetime);

        return $carbon->clone()->setTimezone(config('club.timezone'))->format($format);
    }
}
