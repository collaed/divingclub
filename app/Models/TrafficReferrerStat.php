<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per (date, host): how many non-bot requests arrived with an
 * external referrer from that host. Populated by `traffic:sync-stats`,
 * feeds the "top referrers" table on /admin/analytics.
 *
 * @property int $id
 * @property string $date
 * @property string $host
 * @property int $hits
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrafficReferrerStat extends Model
{
    protected $fillable = ['date', 'host', 'hits'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * Top referring hosts by total hits over the last $days days.
     *
     * @return Collection<int, self>
     */
    public static function top(int $days = 30, int $limit = 15): Collection
    {
        return self::where('date', '>=', today()->subDays($days - 1))
            ->selectRaw('host, sum(hits) as hits')
            ->groupBy('host')
            ->orderByDesc('hits')
            ->limit($limit)
            ->get();
    }
}
