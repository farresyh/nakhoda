<?php

namespace App\Services\Backup;

/**
 * ADR-100 — what one verified artifact is: the identity a release log can quote, and the
 * only thing a caller needs from artifact creation. It exists so the deployment gate can
 * name its restore point without reaching into the store, the manifest or the snapshot.
 */
final class BackupReceipt
{
    public function __construct(
        public readonly string $key,
        public readonly string $manifestKey,
        public readonly int $bytes,
        public readonly string $sha256,
        public readonly string $snapshot,
    ) {}
}
