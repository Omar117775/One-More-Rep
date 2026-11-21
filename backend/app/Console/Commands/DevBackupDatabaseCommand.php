<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Local-only, read-only backup of the default PostgreSQL connection with pg_dump (custom format), verified
 * with pg_restore --list and a SHA-256 checksum.
 *
 * Connection settings come from Laravel's loaded configuration. The password is passed to pg_dump only via
 * the child process environment (PGPASSWORD) and is never printed, logged or written to disk.
 */
class DevBackupDatabaseCommand extends Command
{
    protected $signature = 'dev:backup-database
        {--dir= : Destination directory (default: DEV_BACKUP_DIR or D:\FitnessApp-backups)}
        {--label=manual : Short label added to the file name}';

    protected $description = 'Back up the local development PostgreSQL database with pg_dump and verify it (local only, read-only).';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Refusing to run: APP_ENV must be "local".');

            return self::FAILURE;
        }

        $connection = (string) config('database.default');
        $settings = (array) config("database.connections.{$connection}", []);

        if (($settings['driver'] ?? null) !== 'pgsql') {
            $this->error('Refusing to run: the default connection is not PostgreSQL.');

            return self::FAILURE;
        }

        if (! empty($settings['url'])) {
            $this->error('Refusing to run: the connection uses DB_URL; configure host/database explicitly.');

            return self::FAILURE;
        }

        $host = strtolower((string) ($settings['host'] ?? ''));
        if (! in_array($host, (array) config('dev.provisioning.allowed_hosts', []), true)) {
            $this->error('Refusing to run: database host is not a local loopback host.');

            return self::FAILURE;
        }

        $label = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $this->option('label'))) ?: 'manual';
        $dir = rtrim((string) ($this->option('dir') ?: config('database.dev_backup.dir')), '\\/');
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            $this->error('Could not create the backup directory.');

            return self::FAILURE;
        }

        $bin = rtrim((string) config('database.dev_backup.pg_bin'), '\\/');
        $database = (string) $settings['database'];
        $file = $dir.DIRECTORY_SEPARATOR.$database.'_'.now()->format('Ymd_His').'_'.$label.'.dump';

        $env = ['PGPASSWORD' => (string) ($settings['password'] ?? '')];

        $dump = new Process([
            $bin.DIRECTORY_SEPARATOR.'pg_dump',
            '-h', (string) $settings['host'],
            '-p', (string) ($settings['port'] ?? '5432'),
            '-U', (string) $settings['username'],
            '-d', $database,
            '-F', 'c',
            '-f', $file,
        ], null, $env, null, 600);
        $dump->run();

        if (! $dump->isSuccessful() || ! is_file($file) || filesize($file) === 0) {
            $this->error('pg_dump failed (exit '.$dump->getExitCode().').');
            $this->line(trim($dump->getErrorOutput()));

            return self::FAILURE;
        }

        $list = new Process([$bin.DIRECTORY_SEPARATOR.'pg_restore', '--list', $file], null, null, null, 120);
        $list->run();

        if (! $list->isSuccessful()) {
            $this->error('Verification failed: pg_restore --list could not read the dump.');

            return self::FAILURE;
        }

        $entries = count(array_filter(explode("\n", $list->getOutput()), fn (string $line) => $line !== '' && $line[0] !== ';'));
        $tables = substr_count($list->getOutput(), ' TABLE DATA ');

        $this->info('Backup written and verified.');
        $this->table(['File', 'Bytes', 'TOC entries', 'Table data entries', 'SHA-256'], [[
            $file, filesize($file), $entries, $tables, hash_file('sha256', $file),
        ]]);

        return self::SUCCESS;
    }
}
