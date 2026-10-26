<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\LlmUsageLog;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * ADR-095 S4 — retention is a program, not an intention. The two things that must hold:
 * the default run deletes nothing, and the cutoff is the configured policy rather than a
 * number baked into the command.
 */
class PruneLogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_default_run_reports_and_deletes_nothing(): void
    {
        $old = $this->usageLog(now()->subDays(200));
        $this->reRankerLog(now()->subDays(200));

        $this->artisan('logs:prune')
            ->expectsOutputToContain('llm_usage_logs: 1 row(s) older than')
            ->expectsOutputToContain('re_ranker_logs: 1 row(s) older than')
            ->assertSuccessful();

        $this->assertDatabaseHas('llm_usage_logs', ['id' => $old->id]);
        $this->assertSame(1, DB::table('re_ranker_logs')->count());
    }

    public function test_apply_deletes_only_rows_older_than_the_configured_retention(): void
    {
        Log::spy();

        $old = $this->usageLog(now()->subDays(200));
        $fresh = $this->usageLog(now()->subDays(2));
        $this->reRankerLog(now()->subDays(200));
        $this->reRankerLog(now()->subDays(2));

        $this->artisan('logs:prune', ['--apply' => true])
            ->expectsOutputToContain('llm_usage_logs: deleted 1 row(s)')
            ->expectsOutputToContain('re_ranker_logs: deleted 1 row(s)')
            ->assertSuccessful();

        $this->assertDatabaseMissing('llm_usage_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('llm_usage_logs', ['id' => $fresh->id]);
        $this->assertSame(1, DB::table('re_ranker_logs')->count());
        $this->assertSame(1, DB::table('re_ranker_logs')->where('created_at', '>=', now()->subDays(30))->count());

        Log::shouldHaveReceived('info')
            ->withArgs(fn (string $message, array $context) => $message === 'logs.pruned'
                && $context['deleted'] === ['llm_usage_logs' => 1, 're_ranker_logs' => 1])
            ->once();
    }

    public function test_the_cutoff_is_the_configured_policy_not_a_hardcoded_number(): void
    {
        // The same row survives at 180 days and is deleted at 10 — proving the policy is
        // read from config rather than compiled into the command.
        config(['retention.llm_usage_logs_days' => 180, 'retention.re_ranker_logs_days' => 180]);
        $row = $this->usageLog(now()->subDays(30));

        $this->artisan('logs:prune', ['--apply' => true])->assertSuccessful();
        $this->assertDatabaseHas('llm_usage_logs', ['id' => $row->id]);

        config(['retention.llm_usage_logs_days' => 10]);
        $this->artisan('logs:prune', ['--apply' => true])->assertSuccessful();
        $this->assertDatabaseMissing('llm_usage_logs', ['id' => $row->id]);
    }

    public function test_retention_is_cross_tenant_because_the_scope_would_narrow_it(): void
    {
        // Both tables are BelongsToOrganization. A retention run has no signed-in user, so
        // an Eloquent query would either throw or silently prune one organisation.
        $otherOrg = Organization::factory()->create();
        $this->usageLog(now()->subDays(200), $otherOrg->id);
        $this->usageLog(now()->subDays(200));

        $this->artisan('logs:prune', ['--apply' => true])->assertSuccessful();

        $this->assertSame(0, DB::table('llm_usage_logs')->count(), 'every organisation is pruned');
    }

    public function test_it_is_scheduled_weekly_with_apply(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'logs:prune'));

        $this->assertNotNull($event, 'an unscheduled prune is the same as no retention');
        $this->assertSame('10 4 * * 0', $event->expression);
        $this->assertStringContainsString('--apply', (string) $event->command);
    }

    private function usageLog(\DateTimeInterface $at, ?int $organizationId = null): LlmUsageLog
    {
        $organizationId ??= Organization::factory()->create()->id;

        return LlmUsageLog::factory()->create([
            'organization_id' => $organizationId,
            'model' => 'deepseek-flash',
            'purpose' => 'chat',
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    private function reRankerLog(\DateTimeInterface $at): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'response_status' => 'disambiguation',
            'content' => 'Synthetic disambiguation reply.',
        ]);

        DB::table('re_ranker_logs')->insert([
            'organization_id' => $organization->id,
            'message_id' => $message->id,
            'question_text' => 'Synthetic question.',
            'model' => 'deepseek-flash',
            'sufficient' => false,
            'relevant_chunk_indices' => json_encode([]),
            'reasoning' => 'Synthetic.',
            'chunk_similarity_scores' => json_encode([]),
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }
}
