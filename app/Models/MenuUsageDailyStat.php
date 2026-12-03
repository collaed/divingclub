<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One row per (day, route name), incremented by TrackActivity on every
 * authenticated page view — the "daily counter" behind each bureau menu
 * item, kept far longer than the raw page_visits rows it is derived from
 * (see config/tracking.php) so usage trends survive long after the
 * individual visits they're built from are pruned.
 *
 * @property string $date
 * @property string $route_name
 * @property int $hits
 */
class MenuUsageDailyStat extends Model
{
    protected $fillable = ['date', 'route_name', 'hits'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public static function record(string $routeName): void
    {
        $row = self::firstOrNew(['date' => today(), 'route_name' => $routeName]);
        $row->hits = ($row->hits ?? 0) + 1;
        $row->save();
    }

    /**
     * Sum of hits on $routeName and any of its sub-routes (e.g. the
     * "admin.members.index" menu entry also counts "admin.members.show",
     * "admin.members.edit", ... — anything sharing the same dot-prefix).
     */
    public static function hitsForFeature(string $routeName, int $days): int
    {
        $prefix = Str::endsWith($routeName, '.index') ? Str::beforeLast($routeName, '.index') : $routeName;

        return (int) self::where('date', '>=', today()->subDays($days - 1))
            ->where(fn ($query) => $query->where('route_name', $prefix)->orWhere('route_name', 'like', $prefix.'.%'))
            ->sum('hits');
    }
}
