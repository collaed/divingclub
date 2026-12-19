<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExternalContact;
use App\Models\MailForwardingRule;
use Illuminate\Contracts\View\View;

/**
 * Forwarding Rules, Personal Aliases, and External Contacts used to be
 * three CRUD tables stacked in one accordion row of the Settings →
 * Technical tab. Each is a distinct resource with its own lifecycle, so
 * they get their own page here instead — Settings now just links in.
 */
class MailRoutingController extends Controller
{
    public function index(): View
    {
        return view('admin.mail-routing.index', [
            'forwardingRulesCount' => MailForwardingRule::whereNull('user_id')->count(),
            'personalAliasesCount' => MailForwardingRule::whereNotNull('user_id')->count(),
            'externalContactsCount' => ExternalContact::count(),
        ]);
    }

    public function forwardingRules(): View
    {
        return view('admin.mail-routing.forwarding-rules', [
            'forwardingRules' => MailForwardingRule::whereNull('user_id')->orderBy('from_address')->get(),
        ]);
    }

    public function personalAliases(): View
    {
        return view('admin.mail-routing.personal-aliases', [
            'personalAliases' => MailForwardingRule::whereNotNull('user_id')->with('user.detail')->orderBy('from_address')->get(),
        ]);
    }

    public function externalContacts(): View
    {
        return view('admin.mail-routing.external-contacts', [
            'externalContacts' => ExternalContact::orderBy('email')->get(),
        ]);
    }
}
