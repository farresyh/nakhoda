<?php

namespace App\Console\Commands;

use App\Models\Message;
use App\Services\MessageTransitions;
use App\Services\MessageWriter;
use Illuminate\Console\Command;

/**
 * docs/adr.md ADR-023 #7 — the reliability backstop for the write-ahead
 * assistant message pattern (ADR-023 #7, MessageController docblock). If
 * Next.js's `after()`-scheduled follow-up call (fill in content +
 * response_status after streaming, with retryWithJitter) exhausts every
 * retry — or the process dies before it even gets that far — the row is
 * left stuck at `in_progress` forever with no other mechanism to notice.
 * This command is that mechanism: it doesn't retry anything itself, it just
 * makes the failure visible (`sync_failed`) so it can be found later
 * (Phase 7's unresolved-questions-style review, or a future dashboard) —
 * never silently dropped, per the NFR Reliability requirement PRD §10
 * carries forward from the architecture session.
 */
class SweepStuckMessages extends Command
{
    protected $signature = 'messages:sweep-stuck';

    protected $description = 'Mark assistant messages stuck in_progress past the timeout as sync_failed';

    // 5 minutes — generously past retryWithJitter's own ~63s worst case
    // (6 attempts, doubling from 1s), so this only ever catches genuine
    // failures, never a retry that's still legitimately in flight.
    // ADR-095 — one owner for the window (MessageTransitions::STUCK_AFTER_MINUTES):
    // the report counts a leftover past the same threshold this sweep uses.
    private const STUCK_AFTER_MINUTES = MessageTransitions::STUCK_AFTER_MINUTES;

    public function handle(MessageWriter $writer): int
    {
        // ADR-093 decision 1 — the sweep is an adapter: it selects the
        // candidates and MessageWriter re-reads each one under a row lock,
        // re-asserts "assistant + in_progress + genuinely stale" and writes
        // sync_failed. It can therefore never touch a terminal row.
        $candidates = Message::query()
            ->where('role', 'assistant')
            ->where('response_status', 'in_progress')
            ->where('updated_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->get(['id']);

        $count = 0;
        foreach ($candidates as $candidate) {
            if ($writer->failStuck($candidate, self::STUCK_AFTER_MINUTES)) {
                $count++;
            }
        }

        $this->info("Marked {$count} stuck message(s) as sync_failed.");

        return self::SUCCESS;
    }
}
