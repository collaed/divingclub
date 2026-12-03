<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per (date, host, uri): how many non-bot requests from that
 * referrer host landed on that URI that day. Same population as
 * TrafficReferrerStat — the uri dimension the referrer drill-down on
 * /admin/analytics needs. Populated by `traffic:sync-stats`, same
 * retention as TrafficReferrerStat (config/tracking.php:
 * traffic_uri_retention_days).
 *
 * @property int $id
 * @property string $date
 * @property string $host
 * @property string $uri
 * @property int $hits
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrafficReferrerUriStat extends Model
{
    protected $fillable = ['date', 'host', 'uri', 'hits'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * URIs landed on from one referrer host over the last $days days — the
     * /admin/analytics/referrer/{host} drill-down.
     *
     * @return Collection<int, self>
     */
    public static function forHost(string $host, int $days = 30): Collection
    {
        return self::where('host', $host)
            ->where('date', '>=', today()->subDays($days - 1))
            ->selectRaw('uri, sum(hits) as hits')
            ->groupBy('uri')
            ->orderByDesc('hits')
            ->get();
    }

    /**
     * Referrer hosts that sent traffic to one URI over the last $days days
     * — the "where from" side of the /admin/analytics/uri drill-down.
     *
     * @return Collection<int, self>
     */
    public static function topReferrersForUri(string $uri, int $days = 30, int $limit = 15): Collection
    {
        return self::where('uri', $uri)
            ->where('date', '>=', today()->subDays($days - 1))
            ->selectRaw('host, sum(hits) as hits')
            ->groupBy('host')
            ->orderByDesc('hits')
            ->limit($limit)
            ->get();
    }
}
