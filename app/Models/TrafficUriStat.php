<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per (date, uri, is_bot): how many times that URI was requested
 * that day. Populated by `traffic:sync-stats`, feeds the "most attempted
 * URIs" table on /admin/analytics — scanner-probe URIs are kept (tagged
 * is_bot), not filtered out, since seeing what's being probed is itself
 * useful signal.
 *
 * @property int $id
 * @property string $date
 * @property string $uri
 * @property bool $is_bot
 * @property int $hits
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrafficUriStat extends Model
{
    protected $fillable = ['date', 'uri', 'is_bot', 'hits'];

    protected function casts(): array
    {
        return ['date' => 'date', 'is_bot' => 'boolean'];
    }

    /**
     * Top URIs by total hits over the last $days days.
     *
     * @return Collection<int, self>
     */
    public static function top(int $days = 30, int $limit = 25): Collection
    {
        return self::where('date', '>=', today()->subDays($days - 1))
            ->selectRaw('uri, is_bot, sum(hits) as hits')
            ->groupBy('uri', 'is_bot')
            ->orderByDesc('hits')
            ->limit($limit)
            ->get();
    }

    /**
     * Real-browser pages with the fewest hits over the last $days days —
     * only covers URIs that were hit at least once; a page never requested
     * at all in the window simply has no row and can't appear here.
     *
     * @return Collection<int, self>
     */
    public static function bottom(int $days = 30, int $limit = 15): Collection
    {
        return self::where('date', '>=', today()->subDays($days - 1))
            ->where('is_bot', false)
            ->selectRaw('uri, sum(hits) as hits')
            ->groupBy('uri')
            ->orderBy('hits')
            ->limit($limit)
            ->get();
    }

    /**
     * Daily hit counts (real browser vs. bot/scan) for one URI over the
     * last $days days — the /admin/analytics/uri drill-down's trend chart.
     * Days with no hits are included as zero.
     *
     * @return array{dates: list<string>, real: list<int>, bot: list<int>}
     */
    public static function trendForUri(string $uri, int $days = 30): array
    {
        $since = today()->subDays($days - 1);
        $byDate = self::where('uri', $uri)
            ->where('date', '>=', $since)
            ->selectRaw('date, is_bot, sum(hits) as hits')
            ->groupBy('date', 'is_bot')
            ->get()
            ->groupBy(fn (self $row) => $row->date->format('Y-m-d'));

        $dates = [];
        $real = [];
        $bot = [];
        for ($d = $since->copy(); $d->lte(today()); $d->addDay()) {
            $key = $d->format('Y-m-d');
            $rows = $byDate->get($key, collect());
            $dates[] = $key;
            $real[] = (int) $rows->firstWhere('is_bot', false)?->hits;
            $bot[] = (int) $rows->firstWhere('is_bot', true)?->hits;
        }

        return ['dates' => $dates, 'real' => $real, 'bot' => $bot];
    }
}
