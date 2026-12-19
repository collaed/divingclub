<?php

namespace Tests\Feature;

use App\Models\MembershipFee;
use App\Models\MemberStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class MembershipFeeControllerTest extends TestCase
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

    public function test_guest_cannot_access_membership_fees(): void
    {
        $this->get(route('admin.membership-fees.index'))->assertRedirect(route('login'));
    }

    public function test_index_lists_fees_and_keeps_the_existing_mutation_routes(): void
    {
        $status = MemberStatus::firstOrCreate(['slug' => 'actif'], ['name' => 'Actif']);
        $fee = MembershipFee::create(['season_year' => '2027', 'status_id' => $status->id, 'amount' => 130, 'label' => 'Standard']);

        $this->actingAs($this->admin)
            ->get(route('admin.membership-fees.index'))
            ->assertOk()
            ->assertSee('130.00')
            ->assertSee('Actif')
            ->assertSee(route('admin.settings.membership-fee.store'), false)
            ->assertSee(route('admin.settings.membership-fee.destroy', $fee), false);
    }

    public function test_settings_club_tab_links_out_to_membership_fees_instead_of_listing_the_table(): void
    {
        $status = MemberStatus::firstOrCreate(['slug' => 'actif'], ['name' => 'Actif']);
        MembershipFee::create(['season_year' => '2027', 'status_id' => $status->id, 'amount' => 177, 'label' => 'Unique amount']);

        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee(route('admin.membership-fees.index'), false)
            ->assertDontSee('177.00');
    }
}
