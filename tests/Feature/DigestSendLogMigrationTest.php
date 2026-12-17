<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DigestSendLogMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const PATH_120 = 'database/migrations/2026_12_17_120000_create_dc_digest_send_log_table.php';

    private const PATH_180 = 'database/migrations/2026_12_17_180000_digest_send_log_one_per_user_per_day.php';

    public function test_migrate_from_per_school_digest_schema(): void
    {
        $this->resetDigestSendLogToPerSchoolSchema();

        Artisan::call('migrate', ['--path' => self::PATH_180]);

        $this->assertFalse(Schema::hasColumn('dc_digest_send_log', 'school_id'));
        $this->assertFalse($this->hasIndex('uq_dc_digest_send_log_user_date_school'));
        $this->assertTrue($this->hasIndex('uq_dc_digest_send_log_user_date'));
        $this->assertUserForeignKeyPresent();
    }

    public function test_per_user_migration_is_idempotent_when_rerun(): void
    {
        $this->resetDigestSendLogToPerSchoolSchema();

        Artisan::call('migrate', ['--path' => self::PATH_180]);
        Artisan::call('migrate', ['--path' => self::PATH_180]);

        $this->assertFalse(Schema::hasColumn('dc_digest_send_log', 'school_id'));
        $this->assertTrue($this->hasIndex('uq_dc_digest_send_log_user_date'));
        $this->assertUserForeignKeyPresent();
    }

    /**
     * Mimics production after migrate failed on dropUnique (per-school schema unchanged).
     */
    public function test_per_user_migration_succeeds_when_still_on_per_school_schema(): void
    {
        $this->resetDigestSendLogToPerSchoolSchema();

        $this->assertTrue(Schema::hasColumn('dc_digest_send_log', 'school_id'));
        $this->assertTrue($this->hasIndex('uq_dc_digest_send_log_user_date_school'));

        Artisan::call('migrate', ['--path' => self::PATH_180]);

        $this->assertFalse(Schema::hasColumn('dc_digest_send_log', 'school_id'));
        $this->assertTrue($this->hasIndex('uq_dc_digest_send_log_user_date'));
    }

    private function resetDigestSendLogToPerSchoolSchema(): void
    {
        if (Schema::hasTable('dc_digest_send_log') && ! Schema::hasColumn('dc_digest_send_log', 'school_id')) {
            Artisan::call('migrate:rollback', ['--path' => self::PATH_180]);
        }

        if (! Schema::hasTable('dc_digest_send_log')) {
            Artisan::call('migrate', ['--path' => self::PATH_120]);
        }
    }

    private function hasIndex(string $indexName): bool
    {
        foreach (Schema::getIndexes('dc_digest_send_log') as $index) {
            if (($index['name'] ?? '') === $indexName) {
                return true;
            }
        }

        return false;
    }

    private function assertUserForeignKeyPresent(): void
    {
        $found = false;
        foreach (Schema::getForeignKeys('dc_digest_send_log') as $foreignKey) {
            if (in_array('user_id', $foreignKey['columns'] ?? [], true)) {
                $found = true;

                break;
            }
        }

        $this->assertTrue($found, 'Expected foreign key on dc_digest_send_log.user_id');
    }
}