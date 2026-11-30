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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrafficDailyStat extends Model
{
    protected $fillable = ['date', 'total_requests', 'anon_requests', 'bot_requests', 'unique_ips'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * Daily totals for the last $days days, for the /admin/analytics chart.
     * Days with no synced data are included as zero.
     *
     * @return array{dates: list<string>, total: list<int>, anon: list<int>, bot: list<int>}
     */
    public static function history(int $days = 30): array
    {
        $since = today()->subDays($days - 1);
        $byDay = self::where('date', '>=', $since)->get()->keyBy(fn (self $s) => $s->date->format('Y-m-d'));

        $dates = [];
        $total = [];
        $anon = [];
        $bot = [];
        for ($d = $since->copy(); $d->lte(today()); $d->addDay()) {
            $key = $d->format('Y-m-d');
            $row = $byDay->get($key);
            $dates[] = $key;
            $total[] = $row->total_requests ?? 0;
            $anon[] = $row->anon_requests ?? 0;
            $bot[] = $row->bot_requests ?? 0;
        }

        return ['dates' => $dates, 'total' => $total, 'anon' => $anon, 'bot' => $bot];
    }
}
