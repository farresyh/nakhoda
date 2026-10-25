<?php

namespace App\Services;

/**
 * ADR-093 decision 2 — the pure transition table for assistant message rows.
 *
 * Deliberately database-free: no Eloquent model, no query builder, no HTTP.
 * A caller (MessageWriter, and only MessageWriter) asks this class whether an
 * edge exists and what it means, then performs the write itself inside the
 * row-locked transaction. Keeping the policy separate is what makes "one
 * authoritative writer" reviewable — a new edge can only be added here.
 *
 * Vocabulary:
 *  - in_progress: the write-ahead row (ADR-023 #7), the only mutable state.
 *  - answered / sync_failed: terminal for ADR-093 decision 2 — no further
 *    status write, and no further source write (decision 6).
 *  - instant statuses (canned/blocked/gatekeeper_match/insufficient/
 *    disambiguation/web_search_answered/quota_exceeded): terminal for status,
 *    but still source-writable because the live legacy frontend fills the
 *    status first and attaches sources afterwards (decision 5).
 */
final class MessageTransitions
{
    /**
     * ADR-023 #7 — a write-ahead assistant row older than this with no terminal
     * status is stuck. One owner: the sweep marks it, the metrics report counts
     * it as a leftover, so the two can never disagree about "past the window".
     */
    public const STUCK_AFTER_MINUTES = 5;

    public const IN_PROGRESS = 'in_progress';

    public const ANSWERED = 'answered';

    public const SYNC_FAILED = 'sync_failed';

    /** Zero-cost/low-cost replies written in one legacy step (ADR-032, ADR-080, ADR-087, ADR-029). */
    public const INSTANT_STATUSES = [
        'canned',
        'blocked',
        'gatekeeper_match',
        'insufficient',
        'disambiguation',
        'web_search_answered',
        'quota_exceeded',
    ];

    public const ALL_STATUSES = [
        self::IN_PROGRESS,
        self::ANSWERED,
        self::SYNC_FAILED,
        ...self::INSTANT_STATUSES,
    ];

    /** Perform the write. */
    public const APPLY = 'apply';

    /** Already answered with the exact same payload — acknowledge, write nothing. */
    public const REPLAY = 'replay';

    /** Already answered with a different payload — 409 conflict. */
    public const CONFLICT = 'conflict';

    /** Late failure callback on an answered row — acknowledge the answer, write nothing (ADR-092 #4). */
    public const PRESERVE = 'preserve';

    /**
     * Legacy unversioned answered write. Phase 1 keeps it working: rejecting it
     * with 409 completion_version_required is deferred to phase 2 behind new
     * frontend adoption (ADR-093 decision 6). It is still owned by the table so
     * the compatibility window is explicit, not an accidental fallthrough.
     */
    public const COMPAT = 'compat';

    /** No such edge — the writer rejects with 409 (legacy) / 409 (versioned). */
    public const DENY = 'deny';

    /**
     * Versioned (protocol 1) completion edges.
     *
     * @var array<string, array<string, string>>
     */
    private const VERSIONED = [
        self::IN_PROGRESS => [
            self::ANSWERED => self::APPLY,
            self::SYNC_FAILED => self::APPLY,
        ],
        self::ANSWERED => [
            self::ANSWERED => self::REPLAY,
            self::SYNC_FAILED => self::PRESERVE,
        ],
        // A repeated failure callback is idempotent (ADR-092 #4).
        self::SYNC_FAILED => [
            self::SYNC_FAILED => self::APPLY,
        ],
    ];

    /**
     * Legacy (unversioned PUT) edges. Instant statuses are reachable from
     * in_progress only. A repeat of the same instant status is an
     * acknowledgement handled by the writer (identical payload returns the row
     * untouched, anything else conflicts); every other write onto a row that
     * already has a status is denied, which removes the answered→sync_failed
     * downgrade and the answered-rewrite hole this ADR was filed for.
     *
     * @var array<string, array<string, string>>
     */
    private const LEGACY = [
        self::IN_PROGRESS => [
            self::ANSWERED => self::COMPAT,
            self::SYNC_FAILED => self::APPLY,
            'canned' => self::APPLY,
            'blocked' => self::APPLY,
            'gatekeeper_match' => self::APPLY,
            'insufficient' => self::APPLY,
            'disambiguation' => self::APPLY,
            'web_search_answered' => self::APPLY,
            'quota_exceeded' => self::APPLY,
        ],
    ];

    public static function versionedEdge(?string $from, string $to): string
    {
        if (! in_array($to, [self::ANSWERED, self::SYNC_FAILED], true)) {
            return self::DENY;
        }

        return self::VERSIONED[$from][$to] ?? self::DENY;
    }

    public static function legacyEdge(?string $from, string $to): string
    {
        if (! in_array($to, self::ALL_STATUSES, true)) {
            return self::DENY;
        }

        // A transport retry of the same instant reply is not a new transition.
        // Keeping it idempotent preserves the pre-ADR-093 behaviour without
        // reopening the answered/downgrade holes (those stay denied below).
        if ($from === $to && self::isInstant($from)) {
            return self::APPLY;
        }

        return self::LEGACY[$from][$to] ?? self::DENY;
    }

    public static function isInstant(?string $status): bool
    {
        return $status !== null && in_array($status, self::INSTANT_STATUSES, true);
    }

    /** Terminal for status AND source writes (ADR-093 decisions 2 and 6). */
    public static function isTerminal(?string $status): bool
    {
        return in_array($status, [self::ANSWERED, self::SYNC_FAILED], true);
    }

    /**
     * Decision 5 — instant-status rows accept a replace-set source write so a
     * retried legacy fill-in cannot duplicate citations. Terminal rows do not.
     */
    public static function canWriteSources(?string $status): bool
    {
        return ! self::isTerminal($status);
    }

    /** Decision 2 — answered must carry real text (whitespace-only does not count). */
    public static function requiresNonBlankContent(string $to): bool
    {
        return $to === self::ANSWERED;
    }

    /** Decision 2 — failure rows carry no partial provider text (ADR-092 #4). */
    public static function requiresNullContent(string $to): bool
    {
        return $to === self::SYNC_FAILED;
    }

    /**
     * Decision 3 — an assistant row may only be born as the write-ahead
     * in_progress row (null content, zero sources), and an agent row may not
     * carry a lifecycle status at all.
     *
     * Returns the offending request field, or null when the creation is legal.
     */
    public static function creationViolation(string $role, ?string $status, ?string $content): ?string
    {
        if (! in_array($role, ['agent', 'assistant'], true)) {
            return 'role';
        }

        if ($role === 'agent') {
            return $status === null ? null : 'response_status';
        }

        // Absent status normalises to in_progress instead of creating an
        // assistant row with no lifecycle at all.
        if ($status !== null && $status !== self::IN_PROGRESS) {
            return 'response_status';
        }

        return $content === null ? null : 'content';
    }

    /**
     * The single normalisation both store() and the writer agree on.
     */
    public static function normaliseCreationStatus(string $role, ?string $status): ?string
    {
        return $role === 'assistant' ? self::IN_PROGRESS : null;
    }
}
