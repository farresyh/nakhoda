<?php

namespace App\Contracts;

/**
 * ADR-099 — the one place that knows what the database contained *at the moment of the
 * dump*. The dump and the manifest read the same exported snapshot, so a restored
 * database can be compared to the dump it came from instead of to live production,
 * whose append-only tables drift within minutes.
 */
interface BackupCatalog
{
    /**
     * Laravel-resolved settings of the same source connection that owns the snapshot.
     *
     * @return array<string, mixed>
     */
    public function configuration(): array;

    /**
     * Open a consistent read snapshot and return the identifier to hand to
     * `pg_dump --snapshot`, or null when the connection cannot export one.
     */
    public function open(): ?string;

    /**
     * @return array{
     *     tables: array<string, int>,
     *     public_tables: int,
     *     extensions: array<string, string>,
     *     indexes: int,
     *     constraints: array<string, int>
     * }
     */
    public function describe(): array;

    /** Close the snapshot whether the run succeeded or not. */
    public function close(): void;
}
