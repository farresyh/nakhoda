<?php

namespace App\Services\Backup;

use RuntimeException;

/**
 * ADR-100 — a backup failure carries the stage that produced it, so every caller logs the
 * same vocabulary without knowing the internals of artifact creation, and a message can
 * never be attributed to the wrong step.
 */
final class BackupFailed extends RuntimeException
{
    public function __construct(
        public readonly string $stage,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
