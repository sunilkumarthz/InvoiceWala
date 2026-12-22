<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Makes a dated backup in storage/app/backups/<date>/ holding the database dump,
 * a copy of public/uploads and a copy of .env. Old backups beyond --keep are removed.
 */
class BackupCommand extends Command
{
    /** Backup folders are named like 2026-11-08_020000. Other folders are never pruned. */
    private const NAME_PATTERN = '/^\d{4}-\d{2}-\d{2}_\d{6}$/';

    protected $signature = 'app:backup {--keep= : How many backups to keep (default BACKUP_KEEP or 14)}';

    protected $description = 'Back up the database, uploaded logos/signatures and .env';

    public function handle(): int
    {
        $root = storage_path('app/backups');
        $dir = $root.DIRECTORY_SEPARATOR.now()->format('Y-m-d_His');
        File::ensureDirectoryExists($dir, 0700);

        // A backup is complete or it is removed: a half backup must never count towards --keep.
        try {
            $dump = $this->dumpDatabase($dir);

            if (File::isDirectory(public_path('uploads')) && ! File::copyDirectory(public_path('uploads'), $dir.DIRECTORY_SEPARATOR.'uploads')) {
                throw new \RuntimeException('Could not copy public/uploads.');
            }
            $env = $this->laravel->environmentFilePath();
            if (File::exists($env) && ! File::copy($env, $dir.DIRECTORY_SEPARATOR.'env.backup')) {
                throw new \RuntimeException('Could not copy '.basename($env).'.');
            }
        } catch (\Throwable $e) {
            File::deleteDirectory($dir);
            $this->error('Backup failed: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $this->info('Backup written to '.$dir.' ('.number_format(filesize($dump) / 1024, 1).' KB database dump)');
        $this->prune($root, (int) ($this->option('keep') ?: config('backup.keep', 14)));

        return self::SUCCESS;
    }

    private function dumpDatabase(string $dir): string
    {
        $name = config('database.default');
        $db = config("database.connections.$name");

        if ($db['driver'] === 'sqlite') {
            $target = $dir.DIRECTORY_SEPARATOR.'database.sqlite';
            if (! File::copy($db['database'], $target)) {
                throw new \RuntimeException('Could not copy the SQLite database.');
            }

            return $target;
        }

        if (! in_array($db['driver'], ['mysql', 'mariadb'], true)) {
            throw new \RuntimeException("Backups for the {$db['driver']} driver are not supported.");
        }

        $target = $dir.DIRECTORY_SEPARATOR.$db['database'].'.sql';
        $process = new Process([
            config('backup.mysqldump', 'mysqldump'),
            '--host='.$db['host'],
            '--port='.$db['port'],
            '--user='.$db['username'],
            '--single-transaction',
            '--quick',
            '--routines',
            '--default-character-set=utf8mb4',
            '--databases', $db['database'],
            '--result-file='.$target,
        ], null, ['MYSQL_PWD' => (string) $db['password']], null, 600);
        $process->run();

        if (! $process->isSuccessful() || ! File::exists($target) || filesize($target) === 0) {
            throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'mysqldump produced no output. Set BACKUP_MYSQLDUMP to the full path of mysqldump.');
        }

        return $target;
    }

    private function prune(string $root, int $keep): void
    {
        // Oldest first, by the date in the folder name (modified times change when files are restored).
        $dirs = collect(File::directories($root))
            ->filter(fn ($d) => preg_match(self::NAME_PATTERN, basename($d)))
            ->sortBy(fn ($d) => basename($d))
            ->values();
        $old = $dirs->slice(0, max(0, $dirs->count() - max(1, $keep)));
        foreach ($old as $path) {
            File::deleteDirectory($path);
            $this->line('Removed old backup '.basename($path));
        }
    }
}
