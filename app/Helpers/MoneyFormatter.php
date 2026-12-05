<?php

declare(strict_types=1);

namespace App\Helpers;

class MoneyFormatter
{
    /**
     * The club's LU/FR currency convention: comma decimal separator, space
     * thousands separator (e.g. 1 234,56) — used via the @money directive
     * instead of each view spelling out number_format($x, 2, ',', ' ').
     */
    public static function format(float|int|string|null $amount): string
    {
        return number_format((float) $amount, 2, ',', ' ');
    }
}
