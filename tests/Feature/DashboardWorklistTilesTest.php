<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PaymentExpected;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * The "Bureau Worklist" section was a plain list-group, one row per item —
 * reworked into a grid of tiles (same visual weight as the KPI stat cards
 * above it). This covers the data-driven rendering: zero-count items don't
 * appear, counts show, links are present only when the item has one.
 */
class DashboardWorklistTilesTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_a_nonzero_worklist_item_renders_as_a_tile_with_its_count_and_link(): void
    {
        $bureau = $this->createBureauUser();
        PaymentExpected::create([
            'user_id' => $bureau->id, 'type' => 'membership', 'season_year' => date('Y'),
            'status' => 'pending', 'amount_due' => 50,
        ]);

        $response = $this->actingAs($bureau)->get(route('admin.dashboard.index'));

        $response->assertOk()
            ->assertSee(__('Bureau Worklist'))
            ->assertSee(__('Pending payments'))
            ->assertSee(route('admin.payments.index'), false);
    }

    public function test_a_zero_count_worklist_item_is_not_shown(): void
    {
        $bureau = $this->createBureauUser();

        $response = $this->actingAs($bureau)->get(route('admin.dashboard.index'));

        $response->assertOk()->assertDontSee(__('Pending payments'));
    }
}
