<?php

namespace Tests\Feature\Adversarial;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Runs app:backup against fakes only: a throwaway SQLite file, a temp storage folder,
 * a fake .env and, for the failure case, a "mysqldump" that is really PHP and exits with an error.
 * The real database, storage and .env are never touched.
 */
class BackupTest extends TestCase
{
    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandbox = base_path('storage/framework/testing/backup-'.uniqid());
        foreach (['storage', 'public/uploads', 'env'] as $dir) {
            File::ensureDirectoryExists($this->sandbox.'/'.$dir);
        }
        File::put($this->sandbox.'/db.sqlite', 'fake sqlite bytes');
        File::put($this->sandbox.'/public/uploads/logo.png', 'png');
        File::put($this->sandbox.'/env/.env', 'APP_NAME=Fake');

        $this->app->useStoragePath($this->sandbox.'/storage');
        $this->app->usePublicPath($this->sandbox.'/public');
        $this->app->useEnvironmentPath($this->sandbox.'/env');
        config([
            'database.connections.backup_fake' => ['driver' => 'sqlite', 'database' => $this->sandbox.'/db.sqlite'],
            'database.default' => 'backup_fake',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);
        parent::tearDown();
    }

    private function backups(): array
    {
        return array_map('basename', File::directories($this->sandbox.'/storage/app/backups'));
    }

    public function test_backup_copies_database_uploads_and_env_and_keeps_the_newest(): void
    {
        $root = $this->sandbox.'/storage/app/backups';
        // Three older backups plus a folder that is not a backup and must never be pruned.
        foreach (['2026-01-01_020000', '2026-01-02_020000', '2026-01-03_020000', 'keep-forever'] as $i => $name) {
            File::ensureDirectoryExists($root.'/'.$name);
            touch($root.'/'.$name, time() + 100 - $i); // modified times out of order on purpose
        }

        $this->artisan('app:backup', ['--keep' => 2])->assertSuccessful();

        $backups = $this->backups();
        $this->assertContains('keep-forever', $backups);
        $this->assertContains('2026-01-03_020000', $backups);
        $this->assertNotContains('2026-01-01_020000', $backups);
        $this->assertNotContains('2026-01-02_020000', $backups);
        $new = collect($backups)->first(fn ($b) => $b > '2026-02');
        $this->assertNotNull($new);
        $this->assertFileExists("$root/$new/database.sqlite");
        $this->assertFileExists("$root/$new/uploads/logo.png");
        $this->assertSame('APP_NAME=Fake', File::get("$root/$new/env.backup"));
    }

    public function test_failed_dump_leaves_no_half_backup_and_prunes_nothing(): void
    {
        $root = $this->sandbox.'/storage/app/backups';
        File::ensureDirectoryExists($root.'/2026-01-01_020000');
        config([
            'database.connections.backup_fake' => [
                'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '1', 'database' => 'nothing_here',
                'username' => 'nobody', 'password' => '',
            ],
            // PHP rejects mysqldump's options and exits with an error: a dump that fails.
            'backup.mysqldump' => PHP_BINARY,
        ]);

        $this->artisan('app:backup', ['--keep' => 1])->assertFailed();

        $this->assertSame(['2026-01-01_020000'], $this->backups());
    }

    public function test_failure_after_the_dump_removes_the_partial_backup(): void
    {
        // ".env" is a folder here, so copying it fails after the database dump succeeded.
        File::delete($this->sandbox.'/env/.env');
        File::ensureDirectoryExists($this->sandbox.'/env/.env');

        $this->artisan('app:backup')->assertFailed();

        $this->assertSame([], $this->backups());
    }
}
