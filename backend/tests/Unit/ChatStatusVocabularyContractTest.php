<?php

namespace Tests\Unit;

use App\Services\ChatTurnMetricsReport;
use App\Services\MessageTransitions;
use Tests\TestCase;

/**
 * ADR-095 S1 — the vocabulary is checked in as a contract, and the code must match it
 * exactly. The PHPUnit assertions in `ChatTurnMetricsVocabularyTest` already prove the
 * code is internally consistent; this proves the *record* of that vocabulary is the same
 * thing, so a reader (or the other application) can detect drift without reading PHP.
 *
 * Ownership stays where it was: `MessageTransitions` owns the complete set and
 * `ChatTurnMetricsReport` owns the cohort split. This test fails when either moves
 * without the contract.
 */
class ChatStatusVocabularyContractTest extends TestCase
{
    private const CONTRACT = __DIR__.'/../../..'.'/contracts/chat-status-vocabulary.json';

    /**
     * @return array{version: int, statuses: array<string, string>}
     */
    private function contract(): array
    {
        $path = realpath(__DIR__.'/../../../contracts/chat-status-vocabulary.json');

        $this->assertNotFalse($path, 'contracts/chat-status-vocabulary.json must exist');
        $decoded = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($decoded, 'the vocabulary contract must be valid JSON');
        $this->assertSame(1, $decoded['version'] ?? null, 'bump the version when the vocabulary changes shape');
        $this->assertIsArray($decoded['statuses'] ?? null, 'the contract must declare a statuses map');

        return $decoded;
    }

    public function test_the_contract_declares_exactly_the_writer_vocabulary(): void
    {
        $declared = array_keys($this->contract()['statuses']);
        $owned = MessageTransitions::ALL_STATUSES;

        sort($declared);
        sort($owned);

        $this->assertSame($owned, $declared, 'contracts/chat-status-vocabulary.json drifted from MessageTransitions::ALL_STATUSES');
    }

    public function test_the_contract_reproduces_the_report_cohorts(): void
    {
        $statuses = $this->contract()['statuses'];

        $byCohort = ['retrieval' => [], 'pre_retrieval' => [], 'non_terminal' => []];
        foreach ($statuses as $status => $cohort) {
            $this->assertArrayHasKey($cohort, $byCohort, "unknown cohort '{$cohort}' for {$status}");
            $byCohort[$cohort][] = $status;
        }

        foreach ($byCohort as &$list) {
            sort($list);
        }
        unset($list);

        $retrieval = ChatTurnMetricsReport::RETRIEVAL_COHORT;
        $preRetrieval = ChatTurnMetricsReport::PRE_RETRIEVAL_COHORT;
        sort($retrieval);
        sort($preRetrieval);

        $this->assertSame($retrieval, $byCohort['retrieval']);
        $this->assertSame($preRetrieval, $byCohort['pre_retrieval']);
        $this->assertSame([MessageTransitions::IN_PROGRESS], $byCohort['non_terminal']);
    }
}
