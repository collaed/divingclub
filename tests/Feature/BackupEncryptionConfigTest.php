<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Backups (full DB dump + storage/app/private, which includes medical
 * certs) are only encrypted at rest when backup.backup.password resolves to
 * a real value. A hardcoded `null` here — rather than reading
 * BACKUP_ARCHIVE_PASSWORD — silently produces plain, unencrypted archives.
 */
#[Group('p1')]
class BackupEncryptionConfigTest extends TestCase
{
    public function test_backup_password_is_wired_to_an_env_var_not_a_hardcoded_value(): void
    {
        // Laravel's env() reads through a Dotenv\Repository created once at
        // boot, so mutating putenv()/$_ENV mid-test never reaches it here —
        // asserting the config source itself is the reliable way to guard
        // against this line regressing back to a hardcoded null.
        $source = (string) file_get_contents(base_path('config/backup.php'));

        $this->assertMatchesRegularExpression(
            "/'password'\s*=>\s*env\('BACKUP_ARCHIVE_PASSWORD'\)/",
            $source,
            'config/backup.php must read the backup password from BACKUP_ARCHIVE_PASSWORD — a hardcoded value (especially null) silently disables encryption.'
        );
    }
}
