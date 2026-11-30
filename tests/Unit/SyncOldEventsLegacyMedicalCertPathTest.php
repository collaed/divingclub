<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Console\Commands\SyncOldEvents;
use PHPUnit\Framework\TestCase;

/**
 * Regression test for the double "private/" path bug: synced medical certs
 * were unreachable via Storage::disk('local') because the path handed to it
 * already assumed storage/app/ as the disk root, which it no longer is.
 */
class SyncOldEventsLegacyMedicalCertPathTest extends TestCase
{
    public function test_it_builds_a_path_relative_to_the_local_disk_root_without_a_leading_private_segment(): void
    {
        $path = SyncOldEvents::legacyMedicalCertPath(232, 'Florian DRANCA 232.pdf');

        $this->assertSame('medical/232/Florian DRANCA 232.pdf', $path);
        $this->assertStringStartsNotWith('private/', $path);
    }
}
