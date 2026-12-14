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
 *  - answered / gatekeeper_match / sync_failed: written through the
 *    versioned completion, with no later source changes (ADR-093 / ADR-117).
 *  - other instant statuses (canned/blocked/insufficient/disambiguation/
 *    web_search_answered/quota_exceeded): unchanged legacy status policy.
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

    public const GATEKEEPER_MATCH = 'gatekeeper_match';

    /**
     * ADR-097 — the two AI builder modes are the one producer of assistant
     * turns with no retrieval and therefore no sources at all. ADR-093's path
     * (born in_progress, completed through the versioned contract that requires
     * at least one visible source) cannot express their reply, so they are
     * allowed to birth their own terminal answer — and nothing else.
     */
    public const BUILDER_MODES = ['knowledge_builder', 'scenario_builder'];

    public const SYNC_FAILED = 'sync_failed';

    public const VERSIONED_STATUSES = [self::ANSWERED, self::GATEKEEPER_MATCH, self::SYNC_FAILED];

    /** Zero-cost/low-cost instant replies (ADR-032, ADR-080, ADR-087, ADR-029). */
    public const INSTANT_STATUSES = [
        'canned',
        'blocked',
        self::GATEKEEPER_MATCH,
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
     * Legacy unversioned answered write.
     *
     * ADR-093 decision 6 deferred this rejection to phase 2 behind new-frontend
     * adoption. Phase 2 has landed: the deployed frontend writes every answer
     * through the versioned contract, so the edge is now a named rejection
     * rather than an accidental fallthrough into the instant-status path — an
     * old client gets one stable 409 code it can recognise, and the write
     * cannot create an answered row without sources.
     */
    public const VERSION_REQUIRED = 'version_required';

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
            self::GATEKEEPER_MATCH => self::APPLY,
            self::SYNC_FAILED => self::APPLY,
        ],
        self::ANSWERED => [
            self::ANSWERED => self::REPLAY,
            self::SYNC_FAILED => self::PRESERVE,
        ],
        self::GATEKEEPER_MATCH => [
            self::GATEKEEPER_MATCH => self::REPLAY,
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
            self::ANSWERED => self::VERSION_REQUIRED,
            self::SYNC_FAILED => self::APPLY,
            'canned' => self::APPLY,
            'blocked' => self::APPLY,
            self::GATEKEEPER_MATCH => self::APPLY, // ADR-118: phase-1 bridge for older Next deployments.
            'insufficient' => self::APPLY,
            'disambiguation' => self::APPLY,
            'web_search_answered' => self::APPLY,
            'quota_exceeded' => self::APPLY,
        ],
    ];

    public static function versionedEdge(?string $from, string $to): string
    {
        if (! in_array($to, self::VERSIONED_STATUSES, true)) {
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
        if ($from === $to && self::isInstant($from) && (! self::isTerminal($from) || $from === self::GATEKEEPER_MATCH)) {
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
        return in_array($status, self::VERSIONED_STATUSES, true);
    }

    /**
     * Decision 5 — instant-status rows accept a replace-set source write so a
     * retried legacy fill-in cannot duplicate citations. Terminal rows do not.
     */
    public static function canWriteSources(?string $status): bool
    {
        // ADR-118: MessageWriter restricts the legacy FAQ attach to its
        // first source set or an identical retry during phase 1.
        return ! self::isTerminal($status) || $status === self::GATEKEEPER_MATCH;
    }

    /** Decision 2 — answered must carry real text (whitespace-only does not count). */
    public static function requiresNonBlankContent(string $to): bool
    {
        return in_array($to, [self::ANSWERED, self::GATEKEEPER_MATCH], true);
    }

    /** Decision 2 — failure rows carry no partial provider text (ADR-092 #4). */
    public static function requiresNullContent(string $to): bool
    {
        return $to === self::SYNC_FAILED;
    }

    public static function isBuilderMode(?string $mode): bool
    {
        return $mode !== null && in_array($mode, self::BUILDER_MODES, true);
    }

    /**
     * Blank means no visible character at all — the same boundary ADR-092 set
     * for an answer. Kept as a regex because this class must stay free of every
     * framework import, including the string helpers (a test enforces that).
     */
    private static function isBlank(string $content): bool
    {
        return preg_match('/^[\s\p{Z}\x{200B}\x{FEFF}]*$/u', $content) === 1;
    }

    /**
     * Decision 3 — an assistant row may only be born as the write-ahead
     * in_progress row (null content, zero sources), and an agent row may not
     * carry a lifecycle status at all.
     *
     * ADR-097 adds exactly one exemption: in a builder conversation the
     * assistant row may also be born `answered` with non-blank content,
     * because that producer never has sources to complete it with.
     *
     * Returns the offending request field, or null when the creation is legal.
     */
    public static function creationViolation(string $role, ?string $status, ?string $content, ?string $mode = null): ?string
    {
        if (! in_array($role, ['agent', 'assistant'], true)) {
            return 'role';
        }

        if ($role === 'agent') {
            return $status === null ? null : 'response_status';
        }

        if (self::isBuilderMode($mode)) {
            // One status wide: a built answer is terminal on birth, and no
            // other instant status gains a creation path here.
            if ($status === self::ANSWERED) {
                return $content === null || self::isBlank($content) ? 'content' : null;
            }

            if ($status !== null && $status !== self::IN_PROGRESS) {
                return 'response_status';
            }

            return $content === null ? null : 'content';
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
     *
     * ADR-097 — only a builder answer keeps the terminal status it was born
     * with; every other assistant row normalises to in_progress.
     */
    public static function normaliseCreationStatus(string $role, ?string $status, ?string $mode = null): ?string
    {
        if ($role !== 'assistant') {
            return null;
        }

        return self::isBuilderMode($mode) && $status === self::ANSWERED
            ? self::ANSWERED
            : self::IN_PROGRESS;
    }
}
