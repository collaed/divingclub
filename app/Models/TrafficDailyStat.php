<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per day: request counts from the Caddy access log, classified by
 * `TrafficLogClassifier`. Populated by `traffic:sync-stats`, feeds the
 * /admin/analytics history chart.
 *
 * @property int $id
 * @property string $date
 * @property int $total_requests
 * @property int $anon_requests
 * @property int $bot_requests
 * @property int $unique_ips
 * @property int $total_bytes
 * @property float $duration_sum
 * @property int $status_2xx
 * @property int $status_3xx
 * @property int $status_4xx
 * @property int $status_5xx
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrafficDailyStat extends Model
{
    protected $fillable = [
        'date', 'total_requests', 'anon_requests', 'bot_requests', 'unique_ips',
        'total_bytes', 'duration_sum', 'status_2xx', 'status_3xx', 'status_4xx', 'status_5xx',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * Daily totals for the last $days days, for the /admin/analytics chart.
     * Days with no synced data are included as zero.
     *
     * @return array{dates: list<string>, total: list<int>, anon: list<int>, bot: list<int>,
     *     mb: list<float>, avg_ms: list<int>, status_2xx: list<int>, status_3xx: list<int>,
     *     status_4xx: list<int>, status_5xx: list<int>}
     */
    public static function history(int $days = 30): array
    {
        $since = today()->subDays($days - 1);
        $byDay = self::where('date', '>=', $since)->get()->keyBy(fn (self $s) => $s->date->format('Y-m-d'));

        $dates = [];
        $total = [];
        $anon = [];
        $bot = [];
        $mb = [];
        $avgMs = [];
        $status2xx = [];
        $status3xx = [];
        $status4xx = [];
        $status5xx = [];
        for ($d = $since->copy(); $d->lte(today()); $d->addDay()) {
            $key = $d->format('Y-m-d');
            $row = $byDay->get($key);
            $dates[] = $key;
            $total[] = $row->total_requests ?? 0;
            $anon[] = $row->anon_requests ?? 0;
            $bot[] = $row->bot_requests ?? 0;
            $mb[] = round(($row->total_bytes ?? 0) / 1_048_576, 1);
            $avgMs[] = $row && $row->total_requests > 0 ? (int) round(($row->duration_sum / $row->total_requests) * 1000) : 0;
            $status2xx[] = $row->status_2xx ?? 0;
            $status3xx[] = $row->status_3xx ?? 0;
            $status4xx[] = $row->status_4xx ?? 0;
            $status5xx[] = $row->status_5xx ?? 0;
        }

        return [
            'dates' => $dates, 'total' => $total, 'anon' => $anon, 'bot' => $bot,
            'mb' => $mb, 'avg_ms' => $avgMs,
            'status_2xx' => $status2xx, 'status_3xx' => $status3xx, 'status_4xx' => $status4xx, 'status_5xx' => $status5xx,
        ];
    }
}
