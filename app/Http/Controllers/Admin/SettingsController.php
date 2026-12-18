<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMaintenanceRuleRequest;
use App\Http\Requests\StoreMedicalRuleRequest;
use App\Http\Requests\StoreMembershipFeeRequest;
use App\Models\EquipmentMaintenanceRule;
use App\Models\ExternalContact;
use App\Models\Federation;
use App\Models\MailForwardingRule;
use App\Models\MedicalComplianceRule;
use App\Models\MembershipFee;
use App\Models\MemberStatus;
use App\Models\StatusSet;
use App\Models\ThemeSetting;
use App\Services\LicenseService;
use App\Services\ThemeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SettingsController extends Controller
{
    public function index(): RedirectResponse|View
    {
        return view('admin.settings.index', [
            // Federations are managed on their own page now, but the medical-rule
            // editor here still needs them for its federation picker.
            'federations' => Federation::orderBy('acronym')->get(),
            'statuses' => MemberStatus::orderBy('name')->get(),
            'medicalRules' => MedicalComplianceRule::with('federation')->orderBy('federation_id')->orderBy('age_bracket_low')->get(),
            'maintenanceRules' => EquipmentMaintenanceRule::orderBy('equipment_type')->get(),
            'themeSettings' => ThemeSetting::all_settings(),
            'themePresets' => ThemeService::presets(),
            'membershipFees' => MembershipFee::with('status')->orderBy('season_year', 'desc')->orderBy('status_id')->get(),
            'statusSets' => StatusSet::with('statuses')->orderBy('name')->get(),
            'forwardingRules' => MailForwardingRule::whereNull('user_id')->orderBy('from_address')->get(),
            'personalAliases' => MailForwardingRule::whereNotNull('user_id')->with('user.detail')->orderBy('from_address')->get(),
            'externalContacts' => ExternalContact::orderBy('email')->get(),
        ]);
    }

    // --- Member Statuses ---
    public function storeStatus(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $v = $request->validate(['name' => 'required|string|max:100', 'slug' => 'required|string|max:50|unique:member_statuses', 'description' => 'nullable|string']);
        $status = MemberStatus::create($v);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $status]);
        }

        return back()->with('success', __('Status added.'));
    }

    public function updateStatus(Request $request, MemberStatus $status): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $v = $request->validate(['name' => 'required|string|max:100', 'description' => 'nullable|string']);
        $status->update($v);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $status->fresh()]);
        }

        return back()->with('success', __('Status updated.'));
    }

    /**
     * Delete a member status. Blocked when the status is still referenced so we
     * never orphan members or dues: it cannot be a protected lifecycle slug, and
     * it must have no members assigned and no membership fee defined. Any
     * status-set links are detached first. Deleting a status removes it from the
     * dues status selector automatically (that list is built from this table).
     */
    public function destroyStatus(Request $request, MemberStatus $status): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $reason = null;

        if (in_array($status->slug, MemberStatus::inactiveSlugs(), true)) {
            $reason = __('This is a protected lifecycle status and cannot be deleted.');
        } elseif ($status->users()->exists()) {
            $count = $status->users()->count();
            $reason = __(':count member(s) still have this status. Reassign them first.', ['count' => $count]);
        } elseif (MembershipFee::where('status_id', $status->id)->exists()) {
            $reason = __('A membership fee is defined for this status. Remove the fee first.');
        }

        if ($reason !== null) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $reason], 422);
            }

            return back()->withErrors(['status' => $reason]);
        }

        $status->statusSets()->detach();
        $status->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', __('Status deleted.'));
    }

    // --- Status Sets (eligibility base categories) ---
    public function storeStatusSet(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $v = $request->validate([
            'name' => 'required|string|max:100',
            'slug' => 'required|string|max:50|unique:status_sets,slug',
            'description' => 'nullable|string',
        ]);
        $set = StatusSet::create($v);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'set' => $set]);
        }

        return back()->with('success', __('Status set added.'));
    }

    public function updateStatusSet(Request $request, StatusSet $statusSet): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $v = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'description' => 'sometimes|nullable|string',
            'statuses' => 'sometimes|array',
            'statuses.*' => 'integer|exists:member_statuses,id',
            'default_status_id' => 'sometimes|nullable|integer|exists:member_statuses,id',
        ]);

        $statusSet->update(collect($v)->only(['name', 'description'])->toArray());

        if ($request->has('statuses')) {
            $defaultId = $request->input('default_status_id');
            $sync = [];
            foreach ($request->input('statuses', []) as $statusId) {
                $sync[(int) $statusId] = ['is_default' => (int) $statusId === (int) $defaultId];
            }
            $statusSet->statuses()->sync($sync);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'set' => $statusSet->load('statuses')]);
        }

        return back()->with('success', __('Status set updated.'));
    }

    public function destroyStatusSet(StatusSet $statusSet): RedirectResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $statusSet->delete();

        return back()->with('success', __('Status set deleted.'));
    }

    // --- Medical Compliance Rules ---
    public function storeMedicalRule(StoreMedicalRuleRequest $request): RedirectResponse
    {
        MedicalComplianceRule::create($request->validated());

        return back()->with('success', __('Medical rule added.'));
    }

    /** Save every medical-rule row in one submit. */
    public function bulkUpdateMedicalRules(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $rows = $request->validate([
            'rule' => 'array',
            'rule.*.federation_id' => 'required|exists:federations,id',
            'rule.*.age_bracket_low' => 'required|integer|min:0',
            'rule.*.age_bracket_high' => 'required|integer|min:0|gte:rule.*.age_bracket_low',
            'rule.*.cert_type' => 'required|string|in:gp,ent,cardio,ophthalmologist,other',
            'rule.*.validity_months' => 'required|integer|min:1',
        ])['rule'] ?? [];

        MedicalComplianceRule::whereKey(array_keys($rows))->get()->each(
            fn (MedicalComplianceRule $r) => $r->update($rows[$r->id])
        );

        return back()->with('success', __('Medical rules saved.'));
    }

    public function destroyMedicalRule(MedicalComplianceRule $rule): RedirectResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $rule->delete();

        return back()->with('success', __('Medical rule deleted.'));
    }

    // --- Equipment Maintenance Rules ---
    public function storeMaintenanceRule(StoreMaintenanceRuleRequest $request): RedirectResponse
    {
        $v = $request->validated();
        $v['is_mandatory'] = $request->boolean('is_mandatory');
        EquipmentMaintenanceRule::create($v);

        return back()->with('success', __('Maintenance rule added.'));
    }

    /** Save every maintenance-rule row in one submit. */
    public function bulkUpdateMaintenanceRules(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->can('manage equipment'), 403);

        $rows = $request->validate([
            'rule' => 'array',
            'rule.*.equipment_type' => 'required|string|max:100',
            'rule.*.maintenance_name' => 'required|string|max:255',
            'rule.*.interval_months' => 'required|integer|min:1',
            'rule.*.regulation_reference' => 'nullable|string|max:255',
        ])['rule'] ?? [];

        $checked = (array) $request->input('mandatory', []);

        EquipmentMaintenanceRule::whereKey(array_keys($rows))->get()->each(function (EquipmentMaintenanceRule $r) use ($rows, $checked): void {
            $r->update($rows[$r->id] + ['is_mandatory' => in_array((string) $r->id, $checked, true)]);
        });

        return back()->with('success', __('Maintenance rules saved.'));
    }

    public function destroyMaintenanceRule(EquipmentMaintenanceRule $rule): RedirectResponse
    {
        abort_unless(auth()->user()?->can('manage equipment'), 403);

        $rule->delete();

        return back()->with('success', __('Maintenance rule deleted.'));
    }

    // --- Membership Fees ---
    public function storeMembershipFee(StoreMembershipFeeRequest $request): RedirectResponse
    {
        $v = $request->validated();
        MembershipFee::updateOrCreate(
            ['season_year' => $v['season_year'], 'status_id' => $v['status_id']],
            $v
        );

        return back()->with('success', __('Membership fee saved.'));
    }

    public function destroyMembershipFee(MembershipFee $fee): RedirectResponse
    {
        abort_unless(auth()->user()?->can('manage payments'), 403);

        $fee->delete();

        return back()->with('success', __('Membership fee deleted.'));
    }

    public function updateTheme(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $allowed = ['primary_color', 'secondary_color', 'accent_color', 'header_gradient_start', 'header_gradient_end', 'footer_bg', 'body_bg', 'body_color', 'logo_text', 'logo_emoji', 'logo_accent_text', 'logo_plain_text', 'club_full_name', 'layout_width', 'card_style', 'header_bubbles', 'winter_mode', 'preset', 'club_iban', 'club_bic', 'club_email', 'club_address', 'club_phone', 'club_country', 'club_bank_name', 'dues_cutoff_grace_days', 'fee_taper_reference_date', 'warehouse_address', 'warehouse_lat', 'warehouse_lon', 'club_short_code', 'social_auto_publish', 'fb_group_is_closed', 'fb_group_id', 'fb_publish_enabled', 'ig_publish_enabled', 'ig_account_id', 'license_key', 'ui_style', 'ui_show_icons', 'training_locations', 'social_facebook', 'social_instagram', 'social_youtube', 'social_tiktok', 'social_whatsapp', 'social_x', 'newsletter_article_base_url', 'newsletter_font', 'default_locale', 'site_layout', 'landing_cta_text', 'landing_cta_url', 'landing_cta_until', 'mail_from_address', 'mail_from_name', 'mail_reply_to', 'mail_inbound_address', 'mail_bare_aliases', 'mail_personal_alias_cc', 'mail_contact_cc'];

        // Handle enabled_locales checkbox array separately
        if ($request->has('enabled_locales')) {
            $locales = array_intersect($request->input('enabled_locales', []), array_keys(config('languages', [])));
            ThemeSetting::set('enabled_locales', json_encode(array_values($locales)));
        }

        // Validate constrained values
        if ($request->has('site_layout') && ! array_key_exists($request->input('site_layout'), ThemeService::layoutPresets())) {
            return back()->with('error', __('Invalid site layout.'));
        }
        if ($request->has('ui_style') && ! array_key_exists($request->input('ui_style'), ThemeService::stylePresets())) {
            return back()->with('error', __('Invalid UI style.'));
        }
        if ($request->has('newsletter_font') && ! in_array($request->input('newsletter_font'), ['clean', 'classic', 'sharp', 'modern'], true)) {
            return back()->with('error', __('Invalid newsletter font.'));
        }
        if ($request->has('winter_mode') && ! in_array($request->input('winter_mode'), ['auto', 'on', 'off'], true)) {
            return back()->with('error', __('Invalid winter mode.'));
        }

        foreach ($allowed as $key) {
            if ($request->has($key)) {
                ThemeSetting::set($key, $request->input($key));
            }
        }
        Cache::forget('theme_css');
        Cache::forget('theme_settings');
        if ($request->has('license_key')) {
            LicenseService::flushCache();
        }

        return back()->with('success', __('Theme updated.'));
    }

    public function applyPreset(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $presets = ThemeService::presets();
        $name = $request->input('preset');
        if (! isset($presets[$name])) {
            return back()->with('error', __('Unknown preset.'));
        }
        foreach ($presets[$name] as $k => $v) {
            ThemeSetting::set($k, $v);
        }
        ThemeSetting::set('preset', $name);
        Cache::forget('theme_css');
        Cache::forget('theme_settings');

        return back()->with('success', __('Preset applied: ').$name);
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $request->validate(['logo' => 'required|image|max:2048']);
        $path = $request->file('logo')->store('theme', 'public');
        ThemeSetting::set('logo_image', $path);
        Cache::forget('theme_settings');

        return back()->with('success', __('Logo uploaded.'));
    }

    // --- Mail Forwarding Rules ---
    public function storeForwardingRule(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $v = $request->validate([
            'from_address' => 'required|email|max:255|unique:mail_forwarding_rules,from_address',
            'to_addresses' => 'required|string|max:1000',
            'label' => 'nullable|string|max:255',
        ]);
        $rule = MailForwardingRule::create($v);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'rule' => $rule]);
        }

        return back()->with('success', __('Forwarding rule added.'));
    }

    public function updateForwardingRule(Request $request, MailForwardingRule $rule): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $v = $request->validate([
            'to_addresses' => 'required|string|max:1000',
            'label' => 'nullable|string|max:255',
            'enabled' => 'sometimes|boolean',
        ]);
        $rule->update($v);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'rule' => $rule->fresh()]);
        }

        return back()->with('success', __('Forwarding rule updated.'));
    }

    public function destroyForwardingRule(Request $request, MailForwardingRule $rule): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $rule->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', __('Forwarding rule deleted.'));
    }

    // --- External Contacts ---
    public function storeExternalContact(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $v = $request->validate([
            'email' => 'required|email|max:255|unique:external_contacts,email',
            'name' => 'nullable|string|max:255',
            'company' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'purpose' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'category' => 'nullable|string|max:100',
        ]);

        $contact = ExternalContact::findOrCreateFor($v['email'], $v['name'] ?? null);
        $contact->update(collect($v)->except('email')->toArray() + ['created_by' => auth()->id()]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'contact' => $contact->fresh()]);
        }

        return back()->with('success', __('External contact added.'));
    }

    public function updateExternalContact(Request $request, ExternalContact $contact): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $v = $request->validate([
            'name' => 'nullable|string|max:255',
            'company' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'purpose' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'category' => 'nullable|string|max:100',
        ]);
        $contact->update($v);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'contact' => $contact->fresh()]);
        }

        return back()->with('success', __('External contact updated.'));
    }

    public function destroyExternalContact(Request $request, ExternalContact $contact): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('manage settings'), 403);

        $contact->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', __('External contact deleted.'));
    }
}
