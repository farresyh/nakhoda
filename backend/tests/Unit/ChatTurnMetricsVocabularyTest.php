<?php

namespace Tests\Unit;

use App\Services\ChatTurnMetricsReport;
use App\Services\MessageTransitions;
use PHPUnit\Framework\TestCase;

/**
 * ADR-095 decision 2/8 — the report partitions the status vocabulary. Every
 * status the writer can produce must land in exactly one cohort (retrieval,
 * pre-retrieval) or be the single non-terminal state, so a status added to
 * MessageTransitions fails here instead of silently vanishing from the numbers.
 */
class ChatTurnMetricsVocabularyTest extends TestCase
{
    public function test_every_status_belongs_to_exactly_one_cohort(): void
    {
        $retrieval = ChatTurnMetricsReport::RETRIEVAL_COHORT;
        $preRetrieval = ChatTurnMetricsReport::PRE_RETRIEVAL_COHORT;

        // No status may sit in both cohorts, or the denominator and the line
        // items would disagree about the same turn.
        $this->assertSame([], array_values(array_intersect($retrieval, $preRetrieval)));

        $partitioned = array_merge($retrieval, $preRetrieval, [MessageTransitions::IN_PROGRESS]);
        sort($partitioned);
        $all = MessageTransitions::ALL_STATUSES;
        sort($all);

        $this->assertSame($all, $partitioned, 'every response_status must belong to a cohort');
    }

    public function test_the_latency_sample_is_a_subset_of_the_answered_status(): void
    {
        $this->assertSame([MessageTransitions::ANSWERED], ChatTurnMetricsReport::LATENCY_STATUSES);
    }
}
