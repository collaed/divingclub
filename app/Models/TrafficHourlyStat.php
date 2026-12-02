<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per (date, hour): non-bot request counts from the Caddy access
 * log. Populated by `traffic:sync-stats`, feeds the /admin/analytics
 * day-of-week x hour usage heatmap.
 *
 * @property int $id
 * @property string $date
 * @property int $hour
 * @property int $total_requests
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrafficHourlyStat extends Model
{
    protected $fillable = ['date', 'hour', 'total_requests'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * Total requests per (ISO day-of-week, hour) over the last $days days,
     * for the /admin/analytics heatmap. Day-of-week 1 = Monday ... 7 = Sunday.
     *
     * @return array<int, array<int, int>> [dow => [hour => total]]
     */
    public static function heatmap(int $days = 30): array
    {
        $since = today()->subDays($days - 1);
        $grid = [];
        for ($dow = 1; $dow <= 7; $dow++) {
            for ($hour = 0; $hour < 24; $hour++) {
                $grid[$dow][$hour] = 0;
            }
        }

        self::where('date', '>=', $since)->get()->each(function (self $row) use (&$grid): void {
            $grid[$row->date->isoWeekday()][$row->hour] += $row->total_requests;
        });

        return $grid;
    }
}
