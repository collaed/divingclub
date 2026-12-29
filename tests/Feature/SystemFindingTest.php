<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SystemFinding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemFindingTest extends TestCase
{
    use RefreshDatabase;

    public function test_recording_a_new_key_sets_first_and_last_seen_to_now(): void
    {
        $finding = SystemFinding::record('disk-usage-prod', SystemFinding::CATEGORY_INFRA, SystemFinding::SEVERITY_WARNING, 'Disk 90% full');

        $this->assertDatabaseHas('system_findings', ['key' => 'disk-usage-prod', 'severity' => SystemFinding::SEVERITY_WARNING]);
        $this->assertEquals($finding->first_seen_at->timestamp, $finding->last_seen_at->timestamp);
    }

    public function test_recording_the_same_key_again_keeps_first_seen_but_bumps_last_seen(): void
    {
        $first = SystemFinding::record('disk-usage-prod', SystemFinding::CATEGORY_INFRA, SystemFinding::SEVERITY_WARNING, 'Disk 90% full');
        $this->travel(2)->days();
        $second = SystemFinding::record('disk-usage-prod', SystemFinding::CATEGORY_INFRA, SystemFinding::SEVERITY_CRITICAL, 'Disk 95% full');

        $this->assertDatabaseCount('system_findings', 1);
        $this->assertEquals($first->first_seen_at->timestamp, $second->fresh()->first_seen_at->timestamp);
        $this->assertTrue($second->fresh()->last_seen_at->gt($first->last_seen_at));
        $this->assertSame(SystemFinding::SEVERITY_CRITICAL, $second->fresh()->severity);
    }

    public function test_resolve_clears_an_active_finding_and_removes_it_from_the_active_scope(): void
    {
        SystemFinding::record('stale-pr-91', SystemFinding::CATEGORY_SECURITY, SystemFinding::SEVERITY_INFO, 'PR #91 open 10+ days');

        $this->assertTrue(SystemFinding::resolve('stale-pr-91'));
        $this->assertFalse(SystemFinding::active()->where('key', 'stale-pr-91')->exists());
    }

    public function test_resolving_an_unknown_key_returns_false(): void
    {
        $this->assertFalse(SystemFinding::resolve('does-not-exist'));
    }

    public function test_recording_again_after_resolution_reactivates_it(): void
    {
        SystemFinding::record('kernel-stale', SystemFinding::CATEGORY_SECURITY, SystemFinding::SEVERITY_WARNING, 'Kernel 7 versions stale');
        SystemFinding::resolve('kernel-stale');

        SystemFinding::record('kernel-stale', SystemFinding::CATEGORY_SECURITY, SystemFinding::SEVERITY_WARNING, 'Kernel 8 versions stale');

        $this->assertTrue(SystemFinding::active()->where('key', 'kernel-stale')->exists());
    }
}
