<?php

namespace Tests\Feature;

use App\Contracts\ChatTurnSummarizer;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * ADR-095 decision 1/3 — the S0 report is built from `messages` only: outcome
 * counts cannot be lost the way a client-emitted sample can, because the
 * write-ahead assistant row exists before any provider work and the terminal
 * status is written by the single authoritative writer (ADR-093).
 *
 * The output format is the contract this test pins, one line per bucket plus a
 * totals line, so the numbers can be read in a terminal without a dashboard.
 */
class ChatTurnMetricsReportTest extends TestCase
{
    use RefreshDatabase;

    private function report(array $options = []): string
    {
        $exit = Artisan::call('chat:report-turns', $options);

        return Artisan::output().($exit === 0 ? '' : "\n[exit={$exit}]");
    }

    /**
     * @param  array<string, int>  $statusCounts
     */
    private function assistantTurns(array $statusCounts, int $minutesAgo = 60): void
    {
        foreach ($statusCounts as $status => $count) {
            for ($i = 0; $i < $count; $i++) {
                Message::factory()->create([
                    'role' => 'assistant',
                    'response_status' => $status,
                    'created_at' => now()->subMinutes($minutesAgo),
                    'updated_at' => now()->subMinutes($minutesAgo)->addSeconds(4),
                ]);
            }
        }
    }

    public function test_it_reports_zeroed_totals_when_no_turns_exist(): void
    {
        $output = $this->report(['--days' => 7]);

        $this->assertStringContainsString('created=0', $output);
        $this->assertStringContainsString('terminal=0', $output);
        $this->assertStringContainsString('unknown_statuses=none', $output);
    }

    /**
     * ADR-095 decision 2 — one rate, over turns that reached retrieval. A
     * greeting or an off-topic block is correct behaviour, not a failed answer,
     * so it must not move the rate when the traffic mix changes.
     */
    public function test_it_computes_the_retrieval_cohort_rate_and_excludes_pre_retrieval_statuses(): void
    {
        $this->assistantTurns(['answered' => 3, 'insufficient' => 1]);
        $this->assistantTurns(['canned' => 3, 'blocked' => 2, 'gatekeeper_match' => 1, 'quota_exceeded' => 1]);

        $output = $this->report(['--days' => 7]);

        $this->assertStringContainsString('cohort=4', $output);
        $this->assertStringContainsString('cohort_answered=3', $output);
        $this->assertStringContainsString('answered_rate=0.75', $output);
    }

    public function test_it_reports_no_rate_when_no_turn_reached_retrieval(): void
    {
        $this->assistantTurns(['canned' => 2]);

        $output = $this->report(['--days' => 7]);

        $this->assertStringContainsString('cohort=0', $output);
        $this->assertStringContainsString('answered_rate=none', $output);
    }

    /**
     * ADR-095 decision 3 — counts and a plain duration summary, not a daily
     * percentile: at this volume a p95 would be the second-worst of a handful
     * of samples. A failed turn counts as slow rather than being excluded, so
     * the number cannot improve by losing the tail.
     */
    public function test_it_summarizes_duration_and_counts_failures_as_slow(): void
    {
        $this->turnWith(2, 'answered');
        $this->turnWith(4, 'answered');
        $this->turnWith(30, 'answered');
        $this->turnWith(2, 'sync_failed');

        $output = $this->report(['--days' => 7, '--slow' => 20000]);

        $this->assertStringContainsString('dur_sample=3', $output);
        $this->assertStringContainsString('median_ms=4000', $output);
        $this->assertStringContainsString('max_ms=30000', $output);
        // 1 slow answer + 1 failure, over 4 terminal turns.
        $this->assertStringContainsString('slow_share=0.50', $output);
    }

    /**
     * ADR-097 — a builder conversation stores its turns in the same two columns
     * as chat, but it has no retrieval, no sources and cannot produce a
     * knowledge-base answer, so it must not enter the chat SLO denominator or
     * numerator. Without this filter the fixed builder write path would inflate
     * `answered_rate` with leader-facing authoring chatter.
     */
    public function test_it_excludes_builder_conversations_from_the_chat_turn_cohort(): void
    {
        $this->assistantTurns(['answered' => 2]);

        foreach (['knowledge_builder', 'scenario_builder'] as $mode) {
            $conversation = Conversation::factory()->create(['mode' => $mode]);
            Message::factory()->create([
                'organization_id' => $conversation->organization_id,
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'response_status' => 'answered',
                'created_at' => now()->subMinutes(30),
                'updated_at' => now()->subMinutes(30)->addSeconds(5),
            ]);
        }

        $output = $this->report(['--days' => 7]);

        $this->assertStringContainsString('created=2', $output);
        $this->assertStringContainsString('cohort=2', $output);
        $this->assertStringContainsString('cohort_answered=2', $output);
    }

    private function turnWith(int $durationSeconds, string $status): void
    {
        $createdAt = now()->subMinutes(30);

        Message::factory()->create([
            'role' => 'assistant',
            'response_status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt->copy()->addSeconds($durationSeconds),
        ]);
    }

    /**
     * ADR-095 decision 3 — day buckets for detail, week buckets as the
     * comparison unit. Buckets are keyed by their start date so two runs over
     * overlapping windows line up instead of shifting by the window offset.
     */
    public function test_it_buckets_by_day_and_by_week(): void
    {
        $this->turnAt('2026-10-25 10:00:00', 'answered');
        $this->turnAt('2026-10-24 09:00:00', 'answered');
        $this->turnAt('2026-10-18 15:00:00', 'insufficient');

        $daily = $this->report(['--days' => 9, '--to' => '2026-10-25']);

        $this->assertStringContainsString('2026-10-25 created=1', $daily);
        $this->assertStringContainsString('2026-10-24 created=1', $daily);
        $this->assertStringContainsString('2026-10-18 created=1', $daily);

        $weekly = $this->report(['--days' => 9, '--to' => '2026-10-25', '--bucket' => 'week']);

        // Week of Mon 2026-10-19 holds the 24th and 25th; the 18th belongs to
        // the previous week, which must not be merged into it.
        $this->assertStringContainsString('2026-10-19 created=2', $weekly);
        $this->assertStringContainsString('2026-10-12 created=1', $weekly);
        $this->assertStringNotContainsString('2026-10-18 created=1', $weekly);
    }

    private function turnAt(string $timestamp, string $status): void
    {
        $createdAt = CarbonImmutable::parse($timestamp);

        Message::factory()->create([
            'role' => 'assistant',
            'response_status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt->addSeconds(5),
        ]);
    }

    /**
     * ADR-095 decision 1 — a turn left `in_progress` past the sweep window is
     * reported, not silently dropped from the denominator. The sweep marks one
     * stuck after five minutes (ADR-023 #7), so anything older than that here
     * means the write-ahead row never got a terminal status.
     */
    public function test_it_separates_leftover_in_progress_turns_from_terminal_ones(): void
    {
        $this->turnWith(4, 'answered');
        $this->assistantTurns(['in_progress' => 1], 30);
        $this->assistantTurns(['in_progress' => 1], 1);

        $output = $this->report(['--days' => 7]);

        $this->assertStringContainsString('created=3', $output);
        $this->assertStringContainsString('terminal=1', $output);
        $this->assertStringContainsString('leftover=1', $output);
    }

    /**
     * Only assistant turns in the window count. A user message is not a turn,
     * and a turn outside the window belongs to another report — counting either
     * would inflate the denominator the rate is computed from.
     *
     * Already-green behaviour: proven to bite by mutation (see the receipts),
     * because a test that passes on first run proves nothing.
     */
    public function test_it_ignores_agent_rows_and_turns_outside_the_window(): void
    {
        $this->assistantTurns(['answered' => 1]);
        Message::factory()->create(['role' => 'agent', 'response_status' => null]);
        // Outside the window relative to *now*: a hardcoded date here made the
        // test pass only while the calendar had not moved past it (it went red
        // on 2026-10-26 with an explicit `--to` of 2026-10-25).
        $this->turnAt(now()->subDays(40)->toDateTimeString(), 'answered');

        $output = $this->report(['--days' => 7]);

        $this->assertStringContainsString('totals created=1', $output);
    }

    /**
     * ADR-095 decision 8 — an unknown status means the writer's vocabulary and
     * this report drifted. The row must surface and the command must fail, not
     * quietly disappear from every count. The database enum makes such a value
     * unrepresentable today, so the boundary is mocked deliberately.
     */
    public function test_an_unknown_status_is_reported_and_fails_the_command(): void
    {
        $summary = [
            'window' => ['from' => '2026-10-18', 'to' => '2026-10-25', 'bucket' => 'day'],
            'buckets' => [],
            'totals' => [
                'created' => 1, 'terminal' => 1, 'leftover' => 0, 'by_status' => ['mystery' => 1],
                'cohort' => 0, 'cohort_answered' => 0, 'failed_turns' => 1, 'answered_rate' => null,
                'duration' => ['sample' => 0, 'median_ms' => null, 'max_ms' => null, 'slow_share' => null],
            ],
            'unknown_statuses' => ['mystery'],
        ];

        $this->app->instance(ChatTurnSummarizer::class, new class($summary) implements ChatTurnSummarizer
        {
            /** @param array<string, mixed> $summary */
            public function __construct(private readonly array $summary) {}

            public function summarize(CarbonImmutable $from, CarbonImmutable $to, string $bucket = 'day', ?int $slowThresholdMs = null): array
            {
                return $this->summary;
            }
        });

        $exit = Artisan::call('chat:report-turns');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('unknown_statuses=mystery', Artisan::output());
    }

    /**
     * The report is a platform view: an operator running it must see every
     * tenant's turns whether or not a user happens to be authenticated in the
     * process. The global organisation scope would otherwise narrow the numbers
     * silently once the same summariser is called from an HTTP endpoint (S3).
     */
    public function test_it_counts_every_tenant_regardless_of_the_authenticated_user(): void
    {
        $ownOrg = Organization::factory()->create();
        $otherOrg = Organization::factory()->create();

        $this->turnInOrganization($ownOrg, 'answered');
        $this->turnInOrganization($otherOrg, 'insufficient');

        // A user WITH an organisation is the case that matters: the global scope
        // is inert for a user without one, which is why this fixture sets it.
        $user = User::factory()->create([
            'organization_id' => $ownOrg->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
        $this->actingAs($user);

        $output = $this->report(['--days' => 7]);

        $this->assertStringContainsString('totals created=2', $output);
    }

    private function turnInOrganization(Organization $organization, string $status): void
    {
        $createdAt = now()->subMinutes(45);

        Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => Conversation::factory()->create([
                'organization_id' => $organization->id,
            ])->id,
            'role' => 'assistant',
            'response_status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt->addSeconds(5),
        ]);
    }

    /**
     * ADR-095 decision 3 - the duration summary describes streamed answers only.
     * An instant reply completes in milliseconds and can have its updated_at
     * moved later by a source attach (ADR-093 decision 5), so letting it into the
     * sample would drag the median down and make a slowdown invisible.
     */
    public function test_instant_replies_do_not_enter_the_duration_sample(): void
    {
        $this->turnWith(6, 'answered');
        $this->turnWith(60, 'canned');
        $this->turnWith(60, 'blocked');

        $output = $this->report(['--days' => 7]);

        $this->assertStringContainsString('dur_sample=1', $output);
        $this->assertStringContainsString('median_ms=6000', $output);
    }

    public function test_an_unparseable_to_date_fails_with_a_readable_message(): void
    {
        $exit = Artisan::call('chat:report-turns', ['--to' => 'not-a-date']);
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--to must be a date', $output);
        $this->assertStringNotContainsString('InvalidFormatException', $output);
    }

    /**
     * ADR-095 decision 3 — `slow_share` combines "slow" with "failed", so the
     * failure count has to be printed beside it. Without it a reader sees 0.17
     * and concludes turns are slow, when in production that number was entirely
     * failures and no answered turn had exceeded the threshold at all.
     */
    public function test_the_line_reports_the_failure_count_that_slow_share_includes(): void
    {
        $this->turnWith(5, 'answered');
        $this->turnWith(5, 'sync_failed');

        $output = $this->report(['--days' => 7]);

        $this->assertStringContainsString('failed_turns=1', $output);
        $this->assertStringContainsString('slow_denom=2', $output);
        $this->assertStringContainsString('slow_share=0.50', $output);
    }

    public function test_slow_share_divides_by_answered_plus_failed_without_instant_turn_dilution(): void
    {
        $this->turnWith(5, 'answered');
        $this->turnWith(30, 'answered');
        $this->turnWith(5, 'sync_failed');
        $this->assistantTurns(['disambiguation' => 2, 'canned' => 1]);

        $output = $this->report(['--days' => 7, '--slow' => 20000]);

        $this->assertStringContainsString('terminal=6', $output);
        $this->assertStringContainsString('slow_denom=3', $output);
        $this->assertStringContainsString('slow_share=0.67', $output);
    }
}
