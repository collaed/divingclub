<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per (date, ip, uri): how many times that IP hit that URI that
 * day. Same population as TrafficIpVisit (real app routes, bots excluded)
 * — the uri dimension the IP drill-down on /admin/analytics needs.
 * Populated by `traffic:sync-stats`, same retention as TrafficIpVisit
 * (config/tracking.php: traffic_ip_retention_days), since it's equally
 * identifying.
 *
 * @property int $id
 * @property string $date
 * @property string $ip
 * @property string $uri
 * @property int $hits
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrafficIpUriStat extends Model
{
    protected $fillable = ['date', 'ip', 'uri', 'hits'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * URIs hit by one IP over the last $days days, with total hits and
     * first/last-seen dates — the /admin/analytics/ip/{ip} drill-down.
     *
     * @return Collection<int, self>
     */
    public static function forIp(string $ip, int $days = 30): Collection
    {
        return self::where('ip', $ip)
            ->where('date', '>=', today()->subDays($days - 1))
            ->selectRaw('uri, sum(hits) as hits, min(date) as first_seen, max(date) as last_seen')
            ->groupBy('uri')
            ->orderByDesc('hits')
            ->get();
    }

    /**
     * IPs that hit one URI over the last $days days — the "who" side of
     * the /admin/analytics/uri drill-down.
     *
     * @return Collection<int, self>
     */
    public static function topIpsForUri(string $uri, int $days = 30, int $limit = 15): Collection
    {
        return self::where('uri', $uri)
            ->where('date', '>=', today()->subDays($days - 1))
            ->selectRaw('ip, sum(hits) as hits')
            ->groupBy('ip')
            ->orderByDesc('hits')
            ->limit($limit)
            ->get();
    }
}
