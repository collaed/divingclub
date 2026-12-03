<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuUsageDailyStat;
use App\Models\TrafficDailyStat;
use App\Models\TrafficHourlyStat;
use App\Models\TrafficIpUriStat;
use App\Models\TrafficIpVisit;
use App\Models\TrafficReferrerStat;
use App\Models\TrafficReferrerUriStat;
use App\Models\TrafficUriStat;
use App\Models\TrafficUserAgentStat;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    public function index(): View
    {
        $since = now()->subDays(29);

        return view('admin.analytics.index', [
            'history' => TrafficDailyStat::history(30),
            'topUris' => TrafficUriStat::top(30),
            'bottomUris' => TrafficUriStat::bottom(30),
            'ipVisits' => TrafficIpVisit::recent(30),
            'referrers' => TrafficReferrerStat::top(30),
            'browsers' => TrafficUserAgentStat::byBrowser(30),
            'devices' => TrafficUserAgentStat::byDevice(30),
            'heatmap' => TrafficHourlyStat::heatmap(30),
            'failedLogins' => DB::table('failed_login_attempts')
                ->where('attempted_at', '>=', $since)
                ->selectRaw('DATE(attempted_at) as date, COUNT(*) as hits')
                ->groupBy('date')
                ->orderBy('date')
                ->get()
                ->keyBy(fn ($row) => (string) $row->date),
        ]);
    }

    /** Drill-down: everything one IP did — real app routes it hit, last 30 days. */
    public function ip(string $ip): View
    {
        return view('admin.analytics.ip', [
            'ip' => $ip,
            'uris' => TrafficIpUriStat::forIp($ip, 30),
        ]);
    }

    /** Drill-down: where one referrer host's traffic landed, last 30 days. */
    public function referrer(string $host): View
    {
        return view('admin.analytics.referrer', [
            'host' => $host,
            'uris' => TrafficReferrerUriStat::forHost($host, 30),
        ]);
    }

    /** Drill-down: one URI's daily trend plus who/what sent it traffic, last 30 days. */
    public function uri(Request $request): View
    {
        $uri = (string) $request->query('uri', '');

        return view('admin.analytics.uri', [
            'uri' => $uri,
            'trend' => TrafficUriStat::trendForUri($uri, 30),
            'topIps' => TrafficIpUriStat::topIpsForUri($uri, 30),
            'topReferrers' => TrafficReferrerUriStat::topReferrersForUri($uri, 30),
        ]);
    }

    /**
     * How often each bureau menu item is actually opened, so items that
     * never get used can be told apart from the ones that do.
     */
    public function menuUsage(): View
    {
        $rows = collect(config('admin_menu_catalog.items'))
            ->map(fn (array $item) => $item + [
                'hits_7' => MenuUsageDailyStat::hitsForFeature($item['route'], 7),
                'hits_30' => MenuUsageDailyStat::hitsForFeature($item['route'], 30),
                'hits_90' => MenuUsageDailyStat::hitsForFeature($item['route'], 90),
            ])
            ->sortBy('hits_90')
            ->values();

        return view('admin.analytics.menu-usage', ['rows' => $rows]);
    }
}
