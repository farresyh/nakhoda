<?php

namespace App\Services\Backup;

use App\Contracts\PendingMigrations;
use Illuminate\Database\Migrations\Migrator;
use Throwable;

/**
 * ADR-100 — the migration-set comparison behind the deployment gate.
 *
 * The candidate paths are the ones the migrator itself would run (its registered paths
 * plus `database/migrations`, exactly like `migrate`'s own command composes them), and the
 * recorded names come from the repository table. Both sides are compared as names, so
 * detection costs one query and no PHP includes.
 */
final class MigratorPendingMigrations implements PendingMigrations
{
    public function __construct(private Migrator $migrator) {}

    public function hasPending(): bool
    {
        try {
            $files = [];

            foreach ($this->paths() as $path) {
                foreach (glob(rtrim($path, '/\\').'/*_*.php') ?: [] as $file) {
                    $files[basename($file, '.php')] = true;
                }
            }

            // No visible migration files means we cannot describe the migration set, and an
            // empty set would silently skip the checkpoint. Fail closed.
            if ($files === []) {
                return true;
            }

            if (! $this->migrator->repositoryExists()) {
                return true;
            }

            return array_diff(array_keys($files), $this->migrator->getRepository()->getRan()) !== [];
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * @return array<int, string>
     */
    private function paths(): array
    {
        return array_values(array_unique(array_merge(
            $this->migrator->paths(),
            [database_path('migrations')],
        )));
    }
}
