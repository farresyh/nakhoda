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

    public function test_only_the_bare_prefix_holds_legacy_artifacts(): void
    {
        $paths = new BackupPath;

        $this->assertTrue($paths->isLegacy('backups/nakhoda-20261025-030004.dump'));
        $this->assertFalse($paths->isLegacy('backups/scheduled/nakhoda-20261025-030004.dump'));
        $this->assertFalse($paths->isLegacy('backups/manual/nakhoda-20261025-030004.dump'));
        $this->assertFalse($paths->isLegacy('backups/nakhoda-20261025-030004.dump.json'));
        $this->assertFalse($paths->isLegacy('backups/nested/nakhoda-20261025-030004.dump'));
    }

    /**
     * The weekly run's clock decides which namespace a legacy artifact belongs to, so the
     * classification is a fact about the artifact, not an operator's recollection.
     */
    public function test_a_legacy_artifact_is_weekly_only_at_the_weekly_runs_clock(): void
    {
        $paths = new BackupPath;

        // 2026-10-25 is a Sunday; the weekly run fires at 03:00.
        $this->assertTrue($paths->isWeeklyArtifact('backups/nakhoda-20261025-030004.dump'));
        // Same Sunday, hours later: an operator checkpoint.
        $this->assertFalse($paths->isWeeklyArtifact('backups/nakhoda-20261025-065435.dump'));
        // Saturday afternoon: the pre-migration checkpoint.
        $this->assertFalse($paths->isWeeklyArtifact('backups/nakhoda-20261024-162204.dump'));
        // Not one of this command's artifacts at all.
        $this->assertFalse($paths->isWeeklyArtifact('backups/notes.txt'));
    }
}
