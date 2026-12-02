<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per (date, browser, device): non-bot request counts from the
 * Caddy access log, classified by `TrafficLogClassifier`. Populated by
 * `traffic:sync-stats`, feeds the /admin/analytics browser/device
 * breakdown charts.
 *
 * @property int $id
 * @property string $date
 * @property string $browser
 * @property string $device
 * @property int $hits
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrafficUserAgentStat extends Model
{
    protected $fillable = ['date', 'browser', 'device', 'hits'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /** @return Collection<int, self> */
    public static function byBrowser(int $days = 30): Collection
    {
        return self::where('date', '>=', today()->subDays($days - 1))
            ->selectRaw('browser, sum(hits) as hits')
            ->groupBy('browser')
            ->orderByDesc('hits')
            ->get();
    }

    /** @return Collection<int, self> */
    public static function byDevice(int $days = 30): Collection
    {
        return self::where('date', '>=', today()->subDays($days - 1))
            ->selectRaw('device, sum(hits) as hits')
            ->groupBy('device')
            ->orderByDesc('hits')
            ->get();
    }
}
