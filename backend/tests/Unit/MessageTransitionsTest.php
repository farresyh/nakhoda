<?php

namespace Tests\Unit;

use App\Services\MessageTransitions;
use Tests\TestCase;

/**
 * ADR-093 decision 2 — the transition table is pure policy: it decides what
 * is legal without reading or writing a row. These tests pin every edge so
 * MessageWriter can never be the place a new state machine edge appears.
 */
class MessageTransitionsTest extends TestCase
{
    public function test_versioned_table_allows_only_the_documented_edges(): void
    {
        $this->assertSame(MessageTransitions::APPLY, MessageTransitions::versionedEdge('in_progress', 'answered'));
        $this->assertSame(MessageTransitions::APPLY, MessageTransitions::versionedEdge('in_progress', 'sync_failed'));
        $this->assertSame(MessageTransitions::REPLAY, MessageTransitions::versionedEdge('answered', 'answered'));
        $this->assertSame(MessageTransitions::APPLY, MessageTransitions::versionedEdge('in_progress', 'gatekeeper_match'));
        $this->assertSame(MessageTransitions::REPLAY, MessageTransitions::versionedEdge('gatekeeper_match', 'gatekeeper_match'));
        $this->assertSame(MessageTransitions::PRESERVE, MessageTransitions::versionedEdge('gatekeeper_match', 'sync_failed'));
        $this->assertSame(MessageTransitions::APPLY, MessageTransitions::legacyEdge('in_progress', 'gatekeeper_match'));
        // ADR-092 #4 — a late failure callback acknowledges the saved answer.
        $this->assertSame(MessageTransitions::PRESERVE, MessageTransitions::versionedEdge('answered', 'sync_failed'));
        $this->assertSame(MessageTransitions::APPLY, MessageTransitions::versionedEdge('sync_failed', 'sync_failed'));
    }

    public function test_versioned_table_denies_every_other_edge(): void
    {
        foreach (array_diff(MessageTransitions::INSTANT_STATUSES, ['gatekeeper_match']) as $instant) {
            $this->assertSame(MessageTransitions::DENY, MessageTransitions::versionedEdge($instant, 'answered'), $instant);
            $this->assertSame(MessageTransitions::DENY, MessageTransitions::versionedEdge($instant, 'sync_failed'), $instant);
            $this->assertSame(MessageTransitions::DENY, MessageTransitions::versionedEdge('in_progress', $instant), $instant);
            $this->assertSame(MessageTransitions::DENY, MessageTransitions::versionedEdge('sync_failed', $instant), $instant);
        }
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::versionedEdge('sync_failed', 'answered'));
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::versionedEdge(null, 'answered'));
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::versionedEdge(null, 'sync_failed'));
    }

    public function test_legacy_table_allows_instant_replies_from_in_progress_only(): void
    {
        // Decision 6 — phase 2: an unversioned answered write is rejected with a
        // named outcome so the writer can answer with completion_version_required
        // instead of the generic "already reached a final state" 409.
        $this->assertSame(MessageTransitions::VERSION_REQUIRED, MessageTransitions::legacyEdge('in_progress', 'answered'));
        $this->assertSame(MessageTransitions::APPLY, MessageTransitions::legacyEdge('in_progress', 'sync_failed'));
        foreach (array_diff(MessageTransitions::INSTANT_STATUSES, ['gatekeeper_match']) as $instant) {
            $this->assertSame(MessageTransitions::APPLY, MessageTransitions::legacyEdge('in_progress', $instant), $instant);
        }
    }

    public function test_legacy_table_only_allows_an_identical_instant_retry_onto_a_finished_row(): void
    {
        // Decision 6 approved change #1.
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::legacyEdge('answered', 'sync_failed'));
        // Decision 2 — terminal rows accept no further terminal write.
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::legacyEdge('answered', 'answered'));
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::legacyEdge('in_progress', 'in_progress'));
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::legacyEdge(null, 'answered'));
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::legacyEdge(null, 'canned'));
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::legacyEdge('sync_failed', 'sync_failed'));
        $this->assertSame(MessageTransitions::DENY, MessageTransitions::legacyEdge('sync_failed', 'answered'));
        foreach (array_diff(MessageTransitions::INSTANT_STATUSES, ['gatekeeper_match']) as $instant) {
            $this->assertSame(MessageTransitions::DENY, MessageTransitions::legacyEdge($instant, 'answered'), $instant);
            $this->assertSame(MessageTransitions::DENY, MessageTransitions::legacyEdge($instant, 'sync_failed'), $instant);
            // A transport retry of the same instant reply stays idempotent, so
            // a lost response never surfaces as a spurious 409 to the agent.
            $this->assertSame(MessageTransitions::APPLY, MessageTransitions::legacyEdge($instant, $instant), $instant);
        }
    }

    public function test_instant_and_terminal_classification_drives_source_writability(): void
    {
        foreach (array_diff(MessageTransitions::INSTANT_STATUSES, ['gatekeeper_match']) as $instant) {
            $this->assertTrue(MessageTransitions::isInstant($instant), $instant);
            $this->assertFalse(MessageTransitions::isTerminal($instant), $instant);
            $this->assertTrue(MessageTransitions::canWriteSources($instant), $instant);
        }

        foreach (['answered', 'sync_failed', 'gatekeeper_match'] as $terminal) {
            $this->assertTrue(MessageTransitions::isTerminal($terminal), $terminal);
            $this->assertSame($terminal === 'gatekeeper_match', MessageTransitions::canWriteSources($terminal), $terminal);
            $this->assertSame($terminal === 'gatekeeper_match', MessageTransitions::isInstant($terminal), $terminal);
        }

        $this->assertFalse(MessageTransitions::isTerminal('in_progress'));
        $this->assertTrue(MessageTransitions::canWriteSources('in_progress'));
        // A role=agent row has no lifecycle: it is neither instant nor terminal.
        $this->assertTrue(MessageTransitions::canWriteSources(null));
        $this->assertFalse(MessageTransitions::isTerminal(null));
    }

    public function test_content_rules_are_the_table_guard(): void
    {
        $this->assertTrue(MessageTransitions::requiresNonBlankContent('answered'));
        $this->assertFalse(MessageTransitions::requiresNonBlankContent('sync_failed'));
        $this->assertTrue(MessageTransitions::requiresNonBlankContent('gatekeeper_match'));

        $this->assertTrue(MessageTransitions::requiresNullContent('sync_failed'));
        $this->assertFalse(MessageTransitions::requiresNullContent('answered'));
        $this->assertFalse(MessageTransitions::requiresNullContent('canned'));
    }

    public function test_creation_policy_allows_only_a_write_ahead_assistant_row_and_a_stateless_agent_row(): void
    {
        $this->assertNull(MessageTransitions::creationViolation('assistant', 'in_progress', null));
        // Absent status normalises to in_progress rather than creating an
        // ambiguous assistant row.
        $this->assertNull(MessageTransitions::creationViolation('assistant', null, null));
        $this->assertSame('response_status', MessageTransitions::creationViolation('assistant', 'answered', null));
        $this->assertSame('response_status', MessageTransitions::creationViolation('assistant', 'canned', null));
        $this->assertSame('content', MessageTransitions::creationViolation('assistant', 'in_progress', 'Born with content'));

        $this->assertNull(MessageTransitions::creationViolation('agent', null, 'A question.'));
        $this->assertSame('response_status', MessageTransitions::creationViolation('agent', 'canned', 'A question.'));
        $this->assertSame('response_status', MessageTransitions::creationViolation('agent', 'in_progress', 'A question.'));

        // ADR-097 — the chat mode is the default, so a caller that does not name
        // a mode keeps ADR-093's rule exactly.
        $this->assertSame('response_status', MessageTransitions::creationViolation('assistant', 'answered', 'Text', 'knowledge_assistant'));
        $this->assertSame('response_status', MessageTransitions::creationViolation('assistant', 'answered', 'Text'));
    }

    /**
     * ADR-097 — a builder conversation has no retrieval, so its assistant turn
     * has no sources and can never reach `answered` through versioned
     * completion. It is born complete instead, and only in those two modes.
     */
    public function test_creation_policy_lets_a_builder_mode_birth_its_own_terminal_answer(): void
    {
        foreach (['knowledge_builder', 'scenario_builder'] as $mode) {
            $this->assertNull(MessageTransitions::creationViolation('assistant', 'answered', 'A complete reply.', $mode));
            $this->assertNull(MessageTransitions::creationViolation('assistant', 'in_progress', null, $mode));
            $this->assertSame('content', MessageTransitions::creationViolation('assistant', 'answered', null, $mode));
            $this->assertSame('content', MessageTransitions::creationViolation('assistant', 'answered', '   ', $mode));
            $this->assertSame('content', MessageTransitions::creationViolation('assistant', 'in_progress', 'Text', $mode));
            // The exemption is one status wide, not "any terminal status".
            foreach (['canned', 'blocked', 'insufficient', 'disambiguation', 'sync_failed', 'web_search_answered'] as $status) {
                $this->assertSame('response_status', MessageTransitions::creationViolation('assistant', $status, 'Text', $mode));
            }
            // The builder mode never relaxes the agent row rule.
            $this->assertNull(MessageTransitions::creationViolation('agent', null, 'A question.', $mode));
            $this->assertSame('response_status', MessageTransitions::creationViolation('agent', 'answered', 'A question.', $mode));
        }
    }

    public function test_creation_status_normalisation_keeps_a_builder_answer_terminal(): void
    {
        $this->assertSame('in_progress', MessageTransitions::normaliseCreationStatus('assistant', null));
        $this->assertSame('in_progress', MessageTransitions::normaliseCreationStatus('assistant', 'answered', 'knowledge_assistant'));
        $this->assertSame('answered', MessageTransitions::normaliseCreationStatus('assistant', 'answered', 'knowledge_builder'));
        $this->assertSame('answered', MessageTransitions::normaliseCreationStatus('assistant', 'answered', 'scenario_builder'));
        $this->assertSame('in_progress', MessageTransitions::normaliseCreationStatus('assistant', null, 'knowledge_builder'));
        $this->assertNull(MessageTransitions::normaliseCreationStatus('agent', null));
    }

    public function test_status_list_matches_the_persisted_enum_and_the_policy_is_database_free(): void
    {
        $this->assertSame([
            'in_progress', 'answered', 'sync_failed',
            'canned', 'blocked', 'gatekeeper_match', 'insufficient',
            'disambiguation', 'web_search_answered', 'quota_exceeded',
        ], MessageTransitions::ALL_STATUSES);

        $source = file_get_contents(app_path('Services/MessageTransitions.php'));
        $this->assertStringNotContainsString('use App\\Models', $source);
        $this->assertStringNotContainsString('Illuminate\\', $source);
        $this->assertStringNotContainsString('DB::', $source);
    }
}
