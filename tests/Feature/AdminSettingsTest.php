<?php

namespace Tests\Feature;

use App\Models\ExternalContact;
use App\Models\Federation;
use App\Models\MailForwardingRule;
use App\Models\ThemeSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->createBureauUser();
    }

    public function test_guest_cannot_access_settings(): void
    {
        $this->get(route('admin.settings.index'))->assertRedirect(route('login'));
    }

    public function test_bureau_can_view_settings(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk();
    }

    public function test_settings_page_omits_license_details_when_no_key_is_configured(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertDontSee('Licensed for up to');
    }

    public function test_settings_page_omits_license_details_for_a_tampered_key(): void
    {
        $payload = base64_encode(json_encode(['domain' => 'test.com', 'max_members' => 500, 'expires' => '2030-01-01']));
        ThemeSetting::set('license_key', $payload.'.'.base64_encode('fake-signature'));

        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertDontSee('Licensed for up to');
    }

    public function test_bureau_can_update_theme_colors(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.theme.update'), ['primary_color' => '#ff0000'])
            ->assertRedirect();

        $this->assertEquals('#ff0000', ThemeSetting::get('primary_color'));
    }

    public function test_bureau_can_switch_site_layout(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.theme.update'), ['site_layout' => 'professional'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals('professional', ThemeSetting::get('site_layout'));
    }

    public function test_invalid_layout_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.theme.update'), ['site_layout' => 'hacked'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull(ThemeSetting::get('site_layout'));
    }

    public function test_bureau_can_apply_color_preset(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.theme.preset'), ['preset' => 'coral'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals('#c0392b', ThemeSetting::get('primary_color'));
    }

    public function test_bureau_can_crud_federation(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.federations.store'), [
                'acronym' => 'TEST',
                'full_name' => 'Test Federation',
                'visibility' => 'active',
            ])
            ->assertRedirect();

        $fed = Federation::where('acronym', 'TEST')->first();
        $this->assertNotNull($fed);

        $this->actingAs($this->admin)
            ->put(route('admin.federations.bulk-update'), [
                'fed' => [
                    $fed->id => ['acronym' => 'TST', 'full_name' => 'Test Fed Renamed', 'visibility' => 'recognized'],
                ],
            ])
            ->assertRedirect();

        $this->assertEquals('TST', $fed->fresh()->acronym);
        $this->assertEquals('recognized', $fed->fresh()->visibility);

        $this->actingAs($this->admin)
            ->delete(route('admin.federations.destroy', $fed))
            ->assertRedirect();

        $this->assertNull(Federation::find($fed->id));
    }

    public function test_bureau_can_update_mail_settings(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.theme.update'), [
                'mail_from_address' => 'noreply@clubcep.eu',
                'mail_from_name' => 'CEP',
                'mail_reply_to' => 'reply@clubcep.eu',
                'mail_inbound_address' => 'inbound@clubcep.eu',
            ])
            ->assertRedirect();

        $this->assertSame('noreply@clubcep.eu', ThemeSetting::get('mail_from_address'));
        $this->assertSame('CEP', ThemeSetting::get('mail_from_name'));
        $this->assertSame('reply@clubcep.eu', ThemeSetting::get('mail_reply_to'));
        $this->assertSame('inbound@clubcep.eu', ThemeSetting::get('mail_inbound_address'));
    }

    public function test_guest_cannot_manage_forwarding_rules(): void
    {
        $this->post(route('admin.settings.forwarding-rule.store'), [
            'from_address' => 'info@example.com', 'to_addresses' => 'club@gmail.example',
        ])->assertRedirect(route('login'));
    }

    public function test_bureau_can_crud_a_forwarding_rule(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.forwarding-rule.store'), [
                'from_address' => 'info@example.com', 'to_addresses' => 'club@gmail.example', 'label' => 'Public contact',
            ])
            ->assertRedirect();

        $rule = MailForwardingRule::where('from_address', 'info@example.com')->first();
        $this->assertNotNull($rule);
        $this->assertTrue($rule->enabled);

        $this->actingAs($this->admin)
            ->put(route('admin.settings.forwarding-rule.update', $rule), [
                'to_addresses' => 'other@gmail.example', 'label' => 'Renamed', 'enabled' => false,
            ])
            ->assertRedirect();

        $rule->refresh();
        $this->assertSame('other@gmail.example', $rule->to_addresses);
        $this->assertFalse($rule->enabled);

        $this->actingAs($this->admin)
            ->delete(route('admin.settings.forwarding-rule.destroy', $rule))
            ->assertRedirect();

        $this->assertNull(MailForwardingRule::find($rule->id));
    }

    public function test_forwarding_rule_from_address_must_be_unique(): void
    {
        MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'a@example.com']);

        $this->actingAs($this->admin)
            ->post(route('admin.settings.forwarding-rule.store'), [
                'from_address' => 'info@example.com', 'to_addresses' => 'b@example.com',
            ])
            ->assertSessionHasErrors('from_address');

        $this->assertSame(1, MailForwardingRule::where('from_address', 'info@example.com')->count());
    }

    public function test_guest_cannot_manage_external_contacts(): void
    {
        $this->post(route('admin.settings.external-contact.store'), [
            'email' => 'contact@external.test',
        ])->assertRedirect(route('login'));
    }

    public function test_bureau_can_crud_an_external_contact(): void
    {
        ThemeSetting::set('mail_inbound_address', 'club@prod.clubcep.eu');

        $this->actingAs($this->admin)
            ->post(route('admin.settings.external-contact.store'), [
                'email' => 'contact@external.test', 'name' => 'Contact Name', 'company' => 'ACME',
            ])
            ->assertRedirect();

        $contact = ExternalContact::where('email', 'contact@external.test')->first();
        $this->assertNotNull($contact);
        $this->assertSame('sas+contact-at-external.test@prod.clubcep.eu', $contact->proxy_address);
        $this->assertSame('ACME', $contact->company);

        $this->actingAs($this->admin)
            ->put(route('admin.settings.external-contact.update', $contact), [
                'name' => 'Renamed', 'category' => 'Trip',
            ])
            ->assertRedirect();

        $contact->refresh();
        $this->assertSame('Renamed', $contact->name);
        $this->assertSame('Trip', $contact->category);

        $this->actingAs($this->admin)
            ->delete(route('admin.settings.external-contact.destroy', $contact))
            ->assertRedirect();

        $this->assertNull(ExternalContact::find($contact->id));
    }

    public function test_external_contact_email_must_be_unique(): void
    {
        ExternalContact::create(['email' => 'contact@external.test', 'proxy_address' => 'sas+contact-at-external.test@prod.clubcep.eu']);

        $this->actingAs($this->admin)
            ->post(route('admin.settings.external-contact.store'), ['email' => 'contact@external.test'])
            ->assertSessionHasErrors('email');
    }

    /**
     * Every mutating settings endpoint except storeMedicalRule/
     * storeMaintenanceRule/storeMembershipFee sat only behind the generic
     * bureau route wall — bureau_finance/bureau_technical could rewrite
     * member statuses, theme, and mail-forwarding rules despite
     * PermissionSeeder reserving "manage settings" for bureau_master only.
     */
    public function test_bureau_finance_cannot_mutate_settings_reserved_for_bureau_master(): void
    {
        SpatieRole::findOrCreate('bureau_finance', 'web');
        $finance = $this->createBureauUser();
        $finance->syncRoles(['bureau_finance']);

        $this->actingAs($finance)
            ->post(route('admin.settings.status.store'), ['name' => 'X', 'slug' => 'x'])
            ->assertStatus(403);

        $this->actingAs($finance)
            ->post(route('admin.settings.theme.update'), ['logo_text' => 'Hacked'])
            ->assertStatus(403);

        $this->actingAs($finance)
            ->post(route('admin.settings.forwarding-rule.store'), ['from_address' => 'a@b.com', 'to_addresses' => 'c@d.com'])
            ->assertStatus(403);

        $this->actingAs($finance)
            ->post(route('admin.settings.external-contact.store'), ['email' => 'a@b.com'])
            ->assertStatus(403);
    }

    /**
     * Maintenance-rule mutations deliberately stay scoped to "manage
     * equipment" (matching storeMaintenanceRule's own FormRequest), not
     * "manage settings" — bureau_technical legitimately manages equipment
     * maintenance rules and must not be locked out by this fix.
     */
    public function test_bureau_technical_can_still_manage_maintenance_rules(): void
    {
        SpatieRole::findOrCreate('bureau_technical', 'web');
        $technical = $this->createBureauUser();
        $technical->syncRoles(['bureau_technical']);

        $this->actingAs($technical)
            ->put(route('admin.settings.maintenance-rules.bulk-update'), ['rule' => []])
            ->assertRedirect();
    }
}
