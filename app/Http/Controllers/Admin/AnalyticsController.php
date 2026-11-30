<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TrafficDailyStat;
use App\Models\TrafficIpVisit;
use App\Models\TrafficUriStat;
use Illuminate\Contracts\View\View;

class AnalyticsController extends Controller
{
    public function index(): View
    {
        return view('admin.analytics.index', [
            'history' => TrafficDailyStat::history(30),
            'topUris' => TrafficUriStat::top(30),
            'ipVisits' => TrafficIpVisit::recent(30),
        ]);
    }
}
