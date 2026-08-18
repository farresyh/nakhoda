<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * docs/backup-runbook.md "Scheduled backups" — DO Managed Postgres already
 * keeps its own daily backups (7-day retention), but that's the same
 * provider as the database itself. This is the off-provider copy: a weekly
 * pg_dump pushed to the existing R2 bucket (Storage::disk('r2'), the same
 * disk recordings already use) — no new credentials needed, R2_* is already
 * in .env. Keeps the last RETAIN_COUNT dumps so R2 storage doesn't grow
 * unbounded; DO's own daily backups remain the fast day-of-recovery path,
 * this is disaster recovery if the DO account/cluster itself is lost.
 */
class BackupDatabaseToR2 extends Command
{
    private const RETAIN_COUNT = 8;

    protected $signature = 'backup:database';

    protected $description = 'pg_dump the production database and upload it to the R2 off-provider backup copy';

    public function handle(): int
    {
        $connection = config('database.connections.pgsql');
        $filename = 'nakhoda-'.now()->format('Ymd-His').'.dump';
        $localPath = sys_get_temp_dir().'/'.$filename;

        $result = Process::env(['PGPASSWORD' => $connection['password']])
            ->timeout(600)
            ->run([
                'pg_dump',
                '-h', $connection['host'],
                '-p', (string) $connection['port'],
                '-U', $connection['username'],
                '-d', $connection['database'],
                '-F', 'c',
                '-f', $localPath,
            ]);

        if ($result->failed()) {
            $this->error("pg_dump failed: {$result->errorOutput()}");

            return self::FAILURE;
        }

        Storage::disk('r2')->put("backups/{$filename}", fopen($localPath, 'r'));
        @unlink($localPath);

        $this->info("Uploaded backups/{$filename} to R2.");

        $this->pruneOldBackups();

        return self::SUCCESS;
    }

    private function pruneOldBackups(): void
    {
        $files = collect(Storage::disk('r2')->files('backups'))
            ->sort()
            ->values();

        $toDelete = $files->slice(0, max(0, $files->count() - self::RETAIN_COUNT));

        foreach ($toDelete as $file) {
            Storage::disk('r2')->delete($file);
            $this->info("Pruned old backup: {$file}");
        }
    }
}
