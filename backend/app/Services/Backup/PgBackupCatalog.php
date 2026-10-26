<?php

namespace App\Services\Backup;

use App\Contracts\BackupCatalog;
use Illuminate\Support\Facades\DB;

/**
 * ADR-099 — the PostgreSQL implementation of the dump-time catalog. It holds one
 * read-only transaction open while `pg_dump --snapshot` runs, so the manifest describes
 * exactly the rows the dump contains.
 */
final class PgBackupCatalog implements BackupCatalog
{
    private bool $open = false;

    public function open(): ?string
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return null;
        }

        DB::beginTransaction();
        DB::statement('SET TRANSACTION READ ONLY');
        DB::statement("SET LOCAL statement_timeout = '60s'");
        $this->open = true;

        return DB::selectOne('select pg_export_snapshot() as snapshot')->snapshot;
    }

    public function describe(): array
    {
        $tables = [];

        foreach ($this->publicTables() as $table) {
            $tables[$table] = (int) DB::selectOne('select count(*) as c from "'.$table.'"')->c;
        }

        $extensions = [];

        foreach (DB::select('select extname, extversion from pg_extension order by extname') as $row) {
            $extensions[$row->extname] = $row->extversion;
        }

        $constraints = [];

        foreach (DB::select('select contype, count(*) as n from pg_constraint group by contype order by contype') as $row) {
            $constraints[$row->contype] = (int) $row->n;
        }

        return [
            'tables' => $tables,
            'public_tables' => count($tables),
            'extensions' => $extensions,
            'indexes' => (int) DB::selectOne('select count(*) as c from pg_index')->c,
            'constraints' => $constraints,
        ];
    }

    public function close(): void
    {
        if (! $this->open) {
            return;
        }

        // Nothing was written; rolling back is the proof of that.
        DB::rollBack();
        $this->open = false;
    }

    /**
     * @return array<int, string>
     */
    private function publicTables(): array
    {
        return array_map(
            fn (object $row) => $row->tablename,
            DB::select("select tablename from pg_tables where schemaname = 'public' order by tablename"),
        );
    }
}
