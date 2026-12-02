<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ThemeSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Falling snow + a snowman by the logo, shown site-wide on the shared
 * layout. "auto" (the default) follows the calendar month; bureau can
 * force it on/off from Theme settings instead (admin/settings#theme).
 */
class WinterModeTest extends TestCase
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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_bureau_can_turn_winter_mode_on(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.theme.update'), ['winter_mode' => 'on'])
            ->assertSessionHas('success');

        $this->assertSame('on', ThemeSetting::get('winter_mode'));
    }

    public function test_invalid_winter_mode_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.theme.update'), ['winter_mode' => 'blizzard'])
            ->assertSessionHas('error');

        $this->assertNull(ThemeSetting::get('winter_mode'));
    }

    public function test_auto_mode_shows_snow_in_december(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('dc-snow', false)
            ->assertSee('⛄');
    }

    public function test_auto_mode_hides_snow_outside_december(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15'));

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('dc-snow', false)
            ->assertDontSee('⛄');
    }

    public function test_forcing_winter_mode_on_shows_snow_outside_december(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15'));
        ThemeSetting::set('winter_mode', 'on');

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('dc-snow', false);
    }

    public function test_forcing_winter_mode_off_hides_snow_in_december(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15'));
        ThemeSetting::set('winter_mode', 'off');

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('dc-snow', false);
    }
}
