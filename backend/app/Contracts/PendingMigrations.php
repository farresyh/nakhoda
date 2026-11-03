<?php

namespace App\Contracts;

/**
 * ADR-100 decision 3 — "no pending migration" is the only answer that lets a release skip
 * its checkpoint, so every ambiguous state (missing repository, unreadable table, no
 * files where the app says they live) must answer yes. The detector compares filenames
 * with recorded names; it never loads migration PHP, because a migration that throws on
 * include would otherwise break the gate that exists to protect it.
 */
interface PendingMigrations
{
    public function hasPending(): bool;
}
