<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per (date, ip): how many times that IP hit a real app route that
 * day (bots and scanner-probe URIs are excluded entirely — see
 * TrafficLogClassifier::isRealAppRoute()). Populated by `traffic:sync-stats`,
 * feeds the IP-visits table on /admin/analytics. Shortest retention of the
 * three traffic tables (config/tracking.php) since it's the most identifying.
 *
 * @property int $id
 * @property string $date
 * @property string $ip
 * @property int $hits
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrafficIpVisit extends Model
{
    protected $fillable = ['date', 'ip', 'hits'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * Distinct IPs that hit a real page in the last $days days, with total
     * hits and first/last-seen dates.
     *
     * @return Collection<int, self>
     */
    public static function recent(int $days = 30, int $limit = 100): Collection
    {
        return self::where('date', '>=', today()->subDays($days - 1))
            ->selectRaw('ip, sum(hits) as hits, min(date) as first_seen, max(date) as last_seen')
            ->groupBy('ip')
            ->orderByDesc('hits')
            ->limit($limit)
            ->get();
    }
}
