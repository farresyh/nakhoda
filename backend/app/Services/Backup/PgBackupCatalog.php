<?php

namespace App\Services\Backup;

use App\Contracts\BackupCatalog;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ADR-099 — the PostgreSQL implementation of the dump-time catalog. It holds one
 * read-only transaction open while `pg_dump --snapshot` runs, so the manifest describes
 * exactly the rows the dump contains.
 */
final class PgBackupCatalog implements BackupCatalog
{
    private bool $open = false;

    private ?Connection $source = null;

    public function configuration(): array
    {
        $config = $this->connection()->getConfig();
        // Match the effective endpoint used by Laravel's PostgresConnector.
        $config['database'] = $config['connect_via_database'] ?? $config['database'];
        $config['port'] = $config['connect_via_port'] ?? $config['port'];

        if (! is_string($config['host'] ?? null) || $config['host'] === '') {
            throw new RuntimeException('backup source requires one explicit host');
        }

        $database = $config['database'] ?? null;

        if (! is_string($database) || $database === '' || str_contains($database, '=')
            || preg_match('/^postgres(?:ql)?:\/\//i', $database)) {
            throw new RuntimeException('backup source requires a literal database name');
        }

        return $config;
    }

    private function connection(): Connection
    {
        $connection = $this->source ??= DB::connection('pgsql');

        if ($connection->getDriverName() !== 'pgsql') {
            throw new RuntimeException('backup source must be PostgreSQL');
        }

        return $connection;
    }

    public function open(): ?string
    {
        $connection = $this->connection();

        if ($connection->transactionLevel() !== 0) {
            throw new RuntimeException('backup requires its own transaction');
        }

        $connection->beginTransaction();
        $this->open = true;
        $connection->unprepared('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $connection->statement("SET LOCAL statement_timeout = '60s'");

        return $connection->selectOne('select pg_export_snapshot() as snapshot')->snapshot;
    }

    public function describe(): array
    {
        if (! $this->open) {
            throw new RuntimeException('backup snapshot is not open');
        }

        $tables = [];

        foreach ($this->publicTables() as $table) {
            $tables[$table] = (int) $this->connection()->selectOne('select count(*) as c from "'.$table.'"')->c;
        }

        $extensions = [];

        foreach ($this->connection()->select('select extname, extversion from pg_extension order by extname') as $row) {
            $extensions[$row->extname] = $row->extversion;
        }

        $constraints = [];

        foreach ($this->connection()->select('select contype, count(*) as n from pg_constraint group by contype order by contype') as $row) {
            $constraints[$row->contype] = (int) $row->n;
        }

        return [
            'tables' => $tables,
            'public_tables' => count($tables),
            'extensions' => $extensions,
            'indexes' => (int) $this->connection()->selectOne('select count(*) as c from pg_index')->c,
            'constraints' => $constraints,
        ];
    }

    public function close(): void
    {
        if (! $this->open) {
            return;
        }

        // Nothing was written; rolling back is the proof of that.
        $this->connection()->rollBack();
        $this->open = false;
    }

    /**
     * @return array<int, string>
     */
    private function publicTables(): array
    {
        return array_map(
            fn (object $row) => $row->tablename,
            $this->connection()->select("select tablename from pg_tables where schemaname = 'public' order by tablename"),
        );
    }
}
