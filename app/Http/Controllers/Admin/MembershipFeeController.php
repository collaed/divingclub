<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MembershipFee;
use App\Models\MemberStatus;
use Illuminate\Contracts\View\View;

/**
 * Membership Fees used to be one more CRUD table stacked in the Settings →
 * Club & Finance accordion. It's a Finance concern (gated by "manage
 * payments", same as the Payments pages), so it gets its own page there
 * instead; mutations still go through SettingsController's existing routes.
 */
class MembershipFeeController extends Controller
{
    public function index(): View
    {
        return view('admin.membership-fees.index', [
            'membershipFees' => MembershipFee::with('status')->orderBy('season_year', 'desc')->orderBy('status_id')->get(),
            'statuses' => MemberStatus::orderBy('name')->get(),
        ]);
    }
}
