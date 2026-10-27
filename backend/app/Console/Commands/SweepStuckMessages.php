<?php

namespace App\Console\Commands;

use App\Models\Message;
use App\Models\Scopes\OrganizationScope;
use App\Services\MessageTransitions;
use App\Services\MessageWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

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
        //
        // ADR-098 — three operability rules, because this is the only durable
        // owner of convergence and it has to survive the incident that makes it
        // matter: an explicit cross-tenant scope (ambient auth would silently
        // narrow it to one organisation), batched reads (a mass outage must not
        // become thousands of rows in one process), and per-row isolation (one
        // vanished row must not end the run).
        $staleBefore = now()->subMinutes(self::STUCK_AFTER_MINUTES);
        $count = 0;
        $skipped = 0;

        Message::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('role', 'assistant')
            ->where('response_status', MessageTransitions::IN_PROGRESS)
            ->where('created_at', '<', $staleBefore)
            ->select('id')
            ->chunkById(500, function ($candidates) use ($writer, &$count, &$skipped) {
                foreach ($candidates as $candidate) {
                    try {
                        if ($writer->failStuck($candidate, self::STUCK_AFTER_MINUTES)) {
                            $count++;
                        }
                    } catch (\Throwable $error) {
                        // Per-row isolation keeps the run going, but a skipped
                        // row is the failure this command exists to surface —
                        // so it is counted and it fails the run below, instead
                        // of printing "Marked 0" and exiting 0 during exactly
                        // the incident that matters.
                        $skipped++;
                        Log::warning('messages.sweep_skipped_row', [
                            'message_id' => $candidate->id,
                            'error_class' => $error::class,
                        ]);
                    }
                }
            });

        $this->info("Marked {$count} stuck message(s) as sync_failed.");

        if ($skipped > 0) {
            $this->error("Skipped {$skipped} row(s) that could not be converged — see messages.sweep_skipped_row.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
