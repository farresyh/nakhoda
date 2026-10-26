<?php

namespace Tests\Unit;

use App\Services\Backup\BackupRetention;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * ADR-099 decision 4/5 — retention is a pure decision over identified artifacts, so what
 * may be deleted is testable without a fake disk and cannot be decided differently in a
 * second place.
 */
class BackupRetentionTest extends TestCase
{
    private function scheduled(string $date, int $bytes = 1024): array
    {
        return ['key' => "backups/scheduled/nakhoda-{$date}.dump", 'bytes' => $bytes, 'storedAt' => CarbonImmutable::parse($date)];
    }

    public function test_it_deletes_oldest_first_when_over_the_retention_count(): void
    {
        $artifacts = [
            $this->scheduled('20260104-030000'),
            $this->scheduled('20260102-030000'),
            $this->scheduled('20260103-030000'),
        ];

        $plan = (new BackupRetention)->plan($artifacts, 2);

        $this->assertSame(['backups/scheduled/nakhoda-20260102-030000.dump'], $plan);
    }

    public function test_protection_beats_recency_when_the_protected_key_looks_oldest(): void
    {
        // A clock step can make the artifact this run wrote look like the oldest one; it is
        // protected by key, so the newer one is the only candidate left.
        $artifacts = [
            $this->scheduled('20260103-030000'),
            $this->scheduled('20260101-030000'),
        ];

        $plan = (new BackupRetention)->plan($artifacts, 1, 'backups/scheduled/nakhoda-20260101-030000.dump');

        $this->assertSame(['backups/scheduled/nakhoda-20260103-030000.dump'], $plan);
    }

    public function test_it_ignores_artifacts_it_cannot_identify_or_size(): void
    {
        $artifacts = [
            ['key' => 'backups/scheduled/notes.txt', 'bytes' => 1024, 'storedAt' => null],
            $this->scheduled('20260102-030000', 0),
            $this->scheduled('20260103-030000'),
            $this->scheduled('20260104-030000'),
        ];

        $plan = (new BackupRetention)->plan($artifacts, 1);

        $this->assertSame(['backups/scheduled/nakhoda-20260103-030000.dump'], $plan);
    }

    public function test_it_deletes_nothing_at_or_under_the_retention_count(): void
    {
        $artifacts = [$this->scheduled('20260101-030000'), $this->scheduled('20260102-030000')];

        $this->assertSame([], (new BackupRetention)->plan($artifacts, 2));
        $this->assertSame([], (new BackupRetention)->plan($artifacts, 8));
    }
}
