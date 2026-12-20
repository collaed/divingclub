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
    public function test_backup_password_is_read_from_the_archive_password_env_var(): void
    {
        putenv('BACKUP_ARCHIVE_PASSWORD=test-secret-123');
        $_ENV['BACKUP_ARCHIVE_PASSWORD'] = 'test-secret-123';

        try {
            $config = require base_path('config/backup.php');
            $this->assertSame('test-secret-123', $config['backup']['password']);
        } finally {
            putenv('BACKUP_ARCHIVE_PASSWORD');
            unset($_ENV['BACKUP_ARCHIVE_PASSWORD']);
        }
    }
}
