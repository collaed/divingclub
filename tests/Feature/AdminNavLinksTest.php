<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * The admin dropdown nav (components/layout.blade.php) and the "home4" tile
 * dashboard are the two navigation surfaces bureau actually reaches in this
 * app — components/admin-sidebar.blade.php exists but is not included
 * anywhere. A route added to only one of the two live surfaces (as
 * happened with Mail Aliases / Mailing List Contacts) is unreachable from
 * the other, so this pins both staying in sync.
 */
class AdminNavLinksTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_the_admin_dropdown_nav_reaches_mail_aliases_and_mailing_list_contacts(): void
    {
        // The mega-menu reorg collapsed these into one "Communications" entry
        // (admin.email.index) with a tab strip to the rest of the group — so
        // reachability from the dropdown is now two hops, not a direct link.
        $bureau = $this->createBureauUser();

        $dashboard = $this->actingAs($bureau)->get(route('admin.dashboard.index'));
        $dashboard->assertOk();
        $dashboard->assertSee(route('admin.email.index'), false);

        $communicationsHub = $this->actingAs($bureau)->get(route('admin.email.index'));
        $communicationsHub->assertOk();
        $communicationsHub->assertSee(route('admin.mail-aliases.index'), false);
        $communicationsHub->assertSee(route('admin.mail-list-contacts.index'), false);
    }

    public function test_the_home4_tile_dashboard_links_to_mail_aliases_and_mailing_list_contacts(): void
    {
        $bureau = $this->createBureauUser();

        $response = $this->actingAs($bureau)->get(route('home4'));

        $response->assertOk();
        $response->assertSee(route('admin.mail-aliases.index'), false);
        $response->assertSee(route('admin.mail-list-contacts.index'), false);
    }
}
