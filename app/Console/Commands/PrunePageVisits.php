<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MenuUsageDailyStat;
use App\Models\PageVisit;
use Illuminate\Console\Command;

class PrunePageVisits extends Command
{
    protected $signature = 'tracking:prune';

    protected $description = 'Delete page_visits and menu_usage_daily_stats rows past their configured retention';

    public function handle(): int
    {
        $cutoff = now()->subDays((int) config('tracking.retention_days', 3));
        $deleted = PageVisit::query()->where('created_at', '<', $cutoff)->delete();
        $this->info("Pruned {$deleted} page visit(s) older than {$cutoff->toDateTimeString()}.");

        $menuCutoff = today()->subDays((int) config('tracking.menu_usage_retention_days', 180));
        $deletedMenuStats = MenuUsageDailyStat::query()->where('date', '<', $menuCutoff)->delete();
        $this->info("Pruned {$deletedMenuStats} menu usage stat row(s) older than {$menuCutoff->toDateString()}.");

        return self::SUCCESS;
    }
}
