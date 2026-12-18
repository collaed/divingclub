<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ExternalContact;
use App\Models\ThemeSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExternalContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_find_or_create_for_creates_once_and_reuses_on_a_second_call(): void
    {
        ThemeSetting::set('mail_inbound_address', 'club@prod.clubcep.eu');

        $first = ExternalContact::findOrCreateFor('Jane.Doe@external.test', 'Jane Doe');
        $this->assertSame('jane.doe@external.test', $first->email);
        $this->assertSame('sas+jane.doe-at-external.test@prod.clubcep.eu', $first->proxy_address);
        $this->assertSame('Jane Doe', $first->name);

        $second = ExternalContact::findOrCreateFor('jane.doe@external.test');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ExternalContact::count());
    }

    public function test_a_colliding_proxy_address_gets_a_numeric_suffix(): void
    {
        ThemeSetting::set('mail_inbound_address', 'club@prod.clubcep.eu');

        // Pre-occupy the address that two@example.com would otherwise mint,
        // to exercise the collision path directly.
        ExternalContact::create(['email' => 'someone-else@example.com', 'proxy_address' => 'sas+two-at-example.com@prod.clubcep.eu']);

        $resolved = ExternalContact::findOrCreateFor('two@example.com');

        $this->assertSame('sas+two-at-example.com-2@prod.clubcep.eu', $resolved->proxy_address);
    }

    public function test_resolve_by_proxy_address_is_case_insensitive(): void
    {
        ThemeSetting::set('mail_inbound_address', 'club@prod.clubcep.eu');
        $contact = ExternalContact::findOrCreateFor('someone@external.test');

        $this->assertSame($contact->id, ExternalContact::resolveByProxyAddress(strtoupper($contact->proxy_address))?->id);
        $this->assertNull(ExternalContact::resolveByProxyAddress('sas+nobody@prod.clubcep.eu'));
    }
}
