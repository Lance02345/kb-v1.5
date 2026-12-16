<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

class BackupDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/kb-backup-' . uniqid();
        config(['automation.backup_path' => $this->directory, 'automation.backup_keep' => 2]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_backup_contains_data_and_old_copies_are_removed(): void
    {
        $tool = config('automation.mysqldump');
        if (!is_file($tool) && !(new ExecutableFinder())->find($tool)) {
            $this->markTestSkipped('mysqldump is not installed.');
        }

        File::makeDirectory($this->directory);
        foreach (['2020-01-01-000000', '2020-01-02-000000'] as $date) {
            touch("{$this->directory}/db-{$date}.sql.gz");
        }
        $this->artisan('db:backup')->assertSuccessful();

        $files = glob($this->directory . '/*');
        $this->assertCount(2, $files);

        // Rows made inside the test's transaction aren't visible to mysqldump, so look for migration records.
        $dump = implode('', gzfile(end($files)));
        $this->assertStringContainsString('CREATE TABLE `listings`', $dump);
        $this->assertStringContainsString('2026_12_16_000000_add_automation_columns', $dump);
    }

    public function test_failed_backup_keeps_the_old_ones(): void
    {
        config(['automation.mysqldump' => 'no-such-program']);
        File::makeDirectory($this->directory);
        touch("{$this->directory}/db-2020-01-01-000000.sql.gz");

        $this->artisan('db:backup')->assertFailed();

        $this->assertCount(1, glob($this->directory . '/*'));
    }
}
