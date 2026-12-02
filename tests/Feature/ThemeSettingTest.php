<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ThemeSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ThemeSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_then_get_round_trips(): void
    {
        ThemeSetting::set('club_full_name', 'Demo Diving Club');

        $this->assertSame('Demo Diving Club', ThemeSetting::get('club_full_name'));
    }

    public function test_get_returns_the_default_for_an_unset_key(): void
    {
        $this->assertNull(ThemeSetting::get('never_set'));
        $this->assertSame('fallback', ThemeSetting::get('never_set', 'fallback'));
    }

    public function test_get_returns_the_default_instead_of_crashing_when_the_database_is_not_migrated_yet(): void
    {
        // SetLocale middleware, the theme view composer and the license
        // watermark all call this unconditionally on every request,
        // regardless of route — including, pre-install, the install
        // wizard's own page, before this table exists. A sandboxed sqlite
        // connection, swapped in just for this test, stands in for
        // "freshly installed, not migrated yet".
        $originalDefault = config('database.default');
        config(['database.connections.install_probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        config(['database.default' => 'install_probe']);
        DB::purge('install_probe');

        try {
            $this->assertNull(ThemeSetting::get('default_locale'));
            $this->assertSame('en', ThemeSetting::get('default_locale', 'en'));
        } finally {
            config(['database.default' => $originalDefault]);
            DB::purge('install_probe');
            DB::reconnect();
        }
    }
}
