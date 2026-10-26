<?php

namespace Tests\Unit;

use App\Services\Backup\BackupPath;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * ADR-099 decision 4/5 — one owner of the artifact grammar. Retention parses with the
 * same grammar the writer mints with, so a manifest, a manual checkpoint or a legacy
 * object can never be mistaken for a prunable scheduled artifact.
 */
class BackupPathTest extends TestCase
{
    public function test_it_mints_a_scheduled_key_and_parses_it_back(): void
    {
        $paths = new BackupPath;
        $key = $paths->key(BackupPath::SCHEDULED, CarbonImmutable::parse('2026-10-26 03:00:00'));

        $this->assertSame('backups/scheduled/nakhoda-20261026-030000.dump', $key);
        $this->assertTrue($paths->isScheduled($key));
        $this->assertNotNull($paths->storedAt($key));
        $this->assertSame('2026-10-26 03:00:00', $paths->storedAt($key)->format('Y-m-d H:i:s'));
    }

    public function test_only_the_scheduled_namespace_and_grammar_is_prunable(): void
    {
        $paths = new BackupPath;

        $this->assertFalse($paths->isScheduled('backups/manual/nakhoda-20261026-030000.dump'));
        $this->assertFalse($paths->isScheduled('backups/nakhoda-20261026-030000.dump'));
        $this->assertFalse($paths->isScheduled('backups/scheduled/nakhoda-20261026-030000.dump.json'));
        $this->assertFalse($paths->isScheduled('backups/scheduled/nakhoda-backup.dump'));
        $this->assertFalse($paths->isScheduled('backups/scheduled/README.md'));

        $this->assertNull($paths->storedAt('backups/nakhoda-20261026-030000.dump.json'));
        $this->assertNull($paths->storedAt('backups/scheduled/notes.txt'));
    }

    public function test_a_manifest_key_derives_from_its_artifact(): void
    {
        $paths = new BackupPath;

        $this->assertSame(
            'backups/scheduled/nakhoda-20261026-030000.dump.json',
            $paths->manifestKey('backups/scheduled/nakhoda-20261026-030000.dump'),
        );
    }
}
