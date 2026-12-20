<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\MemberStatus;
use App\Models\ThemeSetting;
use App\Models\User;
use App\Services\GdprErasureService;
use App\Services\ScheduleHeartbeat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Enforces the privacy policy's stated retention period: a lapsed member's
 * account data is erased this many years after their status became
 * "former" (see User::booted(), which stamps status_became_inactive_at).
 * Mirrors the self-service flow in GdprController::confirmErasure() via the
 * shared GdprErasureService — only the audit-log action/actor differ.
 */
class PurgeExpiredMemberData implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(GdprErasureService $erasure): void
    {
        $years = (int) ThemeSetting::get('member_data_retention_years', 3);
        if ($years <= 0) {
            ScheduleHeartbeat::beat('member-retention-purge', 'Disabled (retention years <= 0)');

            return;
        }

        $expired = User::whereIn('status_id', MemberStatus::inactiveIds())
            ->whereNotNull('status_became_inactive_at')
            ->where('status_became_inactive_at', '<=', now()->subYears($years))
            ->get();

        foreach ($expired as $user) {
            $erasure->erase($user, action: 'gdpr_retention_purge');
        }

        if ($expired->isNotEmpty()) {
            Log::info("Member retention purge: erased {$expired->count()} account(s) inactive for over {$years} year(s).");
        }

        ScheduleHeartbeat::beat('member-retention-purge', $expired->isNotEmpty() ? "Erased {$expired->count()}" : null);
    }
}
