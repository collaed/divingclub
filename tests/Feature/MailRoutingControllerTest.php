<?php

namespace Tests\Feature;

use App\Models\ExternalContact;
use App\Models\MailForwardingRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class MailRoutingControllerTest extends TestCase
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

    public function test_guest_cannot_access_mail_routing(): void
    {
        $this->get(route('admin.mail-routing.index'))->assertRedirect(route('login'));
    }

    public function test_index_shows_counts_and_links_to_each_sub_page(): void
    {
        MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'a@example.com']);
        ExternalContact::create(['email' => 'contact@external.test', 'proxy_address' => 'sas+contact-at-external.test@prod.clubcep.eu']);

        $this->actingAs($this->admin)
            ->get(route('admin.mail-routing.index'))
            ->assertOk()
            ->assertSee('1 active')
            ->assertSee(route('admin.mail-routing.forwarding-rules'), false)
            ->assertSee(route('admin.mail-routing.personal-aliases'), false)
            ->assertSee(route('admin.mail-routing.external-contacts'), false);
    }

    public function test_forwarding_rules_page_lists_rules_and_keeps_the_existing_mutation_routes(): void
    {
        $rule = MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'a@example.com', 'label' => 'Contact']);

        $this->actingAs($this->admin)
            ->get(route('admin.mail-routing.forwarding-rules'))
            ->assertOk()
            ->assertSee('info@example.com')
            ->assertSee(route('admin.settings.forwarding-rule.store'), false)
            ->assertSee(route('admin.settings.forwarding-rule.update', $rule), false);
    }

    public function test_personal_aliases_page_lists_activated_aliases(): void
    {
        $member = $this->createMemberUser();
        MailForwardingRule::create(['user_id' => $member->id, 'from_address' => 'sas.member@example.com', 'to_addresses' => $member->primary_email]);

        $this->actingAs($this->admin)
            ->get(route('admin.mail-routing.personal-aliases'))
            ->assertOk()
            ->assertSee('sas.member@example.com');
    }

    public function test_external_contacts_page_lists_contacts_and_keeps_the_existing_mutation_routes(): void
    {
        $contact = ExternalContact::create(['email' => 'contact@external.test', 'proxy_address' => 'sas+contact-at-external.test@prod.clubcep.eu']);

        $this->actingAs($this->admin)
            ->get(route('admin.mail-routing.external-contacts'))
            ->assertOk()
            ->assertSee('contact@external.test')
            ->assertSee(route('admin.settings.external-contact.store'), false)
            ->assertSee(route('admin.settings.external-contact.update', $contact), false);
    }

    public function test_settings_technical_tab_links_out_to_mail_routing_instead_of_listing_the_tables(): void
    {
        // "info@example.com" is also config('club.contact_email')'s own
        // fallback, used as an unrelated placeholder elsewhere on this page —
        // a from_address that can't collide with that keeps this assertion honest.
        MailForwardingRule::create(['from_address' => 'forward-test@example.com', 'to_addresses' => 'a@example.com']);

        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee(route('admin.mail-routing.index'), false)
            ->assertDontSee('forward-test@example.com');
    }
}
