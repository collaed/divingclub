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
}
