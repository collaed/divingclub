<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemFinding;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Read-only view onto SystemFinding rows written by the daily-audit jobs
 * (.github/workflows/daily-audit.yml and deploy/system-health-check.sh) —
 * this controller never runs any check itself, see those two files instead.
 */
class SystemHealthController extends Controller
{
    public function index(): View
    {
        $findings = SystemFinding::active()->get()->sortBy(fn (SystemFinding $f) => $f->severityRank())->groupBy('category');

        return view('admin.system-health.index', compact('findings'));
    }

    public function dismiss(SystemFinding $systemFinding): RedirectResponse
    {
        $systemFinding->update(['resolved_at' => now()]);

        return back()->with('success', __('Finding dismissed.'));
    }
}
