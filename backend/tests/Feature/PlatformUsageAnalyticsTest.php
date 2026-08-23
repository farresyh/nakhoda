<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\LlmUsageLog;
use App\Models\Message;
use App\Models\Organization;
use App\Models\RoleplaySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-069 #2/#5/#6 — Platform Admin "Usage Analytics" page:
 * cross-org date-range report (PlatformUsageAnalyticsController), the
 * UsageService range-variant methods it's built on, and the
 * estimated_cost_usd column it adds once llm_usage_logs has rows.
 */
class PlatformUsageAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'organization_id' => null,
            'role' => 'platform_admin',
            'status' => 'active',
        ]);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    private function answeredMessage(Organization $organization, User $agent, array $overrides = []): Message
    {
        $conversation = Conversation::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
        ]);

        return Message::factory()->create(array_merge([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'response_status' => 'answered',
        ], $overrides));
    }

    public function test_index_returns_every_organization_with_counts_in_range(): void
    {
        $admin = $this->platformAdmin();
        $orgA = Organization::factory()->create(['name' => 'Org A']);
        $orgB = Organization::factory()->create(['name' => 'Org B']);
        $agentA = $this->agent($orgA);
        $agentB = $this->agent($orgB);
        $this->answeredMessage($orgA, $agentA);
        $this->answeredMessage($orgA, $agentA);
        $this->answeredMessage($orgB, $agentB);
        RoleplaySession::factory()->create(['organization_id' => $orgB->id, 'agent_id' => $agentB->id]);

        $response = $this->actingAs($admin)->getJson('/api/platform/usage-analytics')->assertOk();

        $rows = collect($response->json('organizations'));
        $this->assertSame(2, $rows->firstWhere('organization_id', $orgA->id)['chat_count']);
        $this->assertSame(0, $rows->firstWhere('organization_id', $orgA->id)['roleplay_count']);
        $this->assertSame(1, $rows->firstWhere('organization_id', $orgB->id)['chat_count']);
        $this->assertSame(1, $rows->firstWhere('organization_id', $orgB->id)['roleplay_count']);
    }

    public function test_index_defaults_to_the_last_30_days_when_no_range_given(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $this->answeredMessage($organization, $agent, ['created_at' => now()->subDays(45)]);
        $this->answeredMessage($organization, $agent, ['created_at' => now()->subDays(5)]);

        $response = $this->actingAs($admin)->getJson('/api/platform/usage-analytics')->assertOk();

        $row = collect($response->json('organizations'))->firstWhere('organization_id', $organization->id);
        $this->assertSame(1, $row['chat_count']);
    }

    public function test_index_honors_an_explicit_date_range_spanning_a_calendar_month_boundary(): void
    {
        // The whole point of ADR-069 #2 — a trial org's window doesn't
        // align to the 1st of the month, unlike UsageService's
        // enforcement-side currentPeriodStart()/End().
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $inRange = now()->subDays(20);
        $outOfRange = now()->subDays(40);
        $this->answeredMessage($organization, $agent, ['created_at' => $inRange]);
        $this->answeredMessage($organization, $agent, ['created_at' => $outOfRange]);

        $response = $this->actingAs($admin)->getJson('/api/platform/usage-analytics?'.http_build_query([
            'from' => now()->subDays(25)->toDateString(),
            'to' => now()->toDateString(),
        ]))->assertOk();

        $row = collect($response->json('organizations'))->firstWhere('organization_id', $organization->id);
        $this->assertSame(1, $row['chat_count']);
    }

    public function test_show_returns_per_agent_breakdown_for_one_organization(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);
        $this->answeredMessage($organization, $agentA);
        $this->answeredMessage($organization, $agentA);
        $this->answeredMessage($organization, $agentB);

        $response = $this->actingAs($admin)
            ->getJson("/api/platform/usage-analytics/{$organization->id}")
            ->assertOk();

        $response->assertJsonPath('pools.chat.used', 3);
        $users = collect($response->json('pools.chat.users'));
        $this->assertSame(2, $users->firstWhere('agent_id', $agentA->id)['used']);
        $this->assertSame(1, $users->firstWhere('agent_id', $agentB->id)['used']);
    }

    public function test_show_returns_cost_breakdown_grouped_by_purpose(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        LlmUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'model' => 'deepseek-chat',
            'purpose' => 'chat',
            'prompt_tokens' => 100,
            'cached_tokens' => 0,
            'completion_tokens' => 50,
        ]);
        LlmUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'model' => 'deepseek-chat',
            'purpose' => 'knowledge_builder',
            'prompt_tokens' => 200,
            'cached_tokens' => 0,
            'completion_tokens' => 300,
        ]);
        LlmUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'model' => 'deepseek-chat',
            'purpose' => 'knowledge_builder',
            'prompt_tokens' => 100,
            'cached_tokens' => 0,
            'completion_tokens' => 100,
        ]);

        $response = $this->actingAs($admin)
            ->getJson("/api/platform/usage-analytics/{$organization->id}")
            ->assertOk();

        $breakdown = collect($response->json('cost_breakdown'));
        $chatRow = $breakdown->firstWhere('purpose', 'chat');
        $builderRow = $breakdown->firstWhere('purpose', 'knowledge_builder');

        $this->assertSame(1, $chatRow['count']);
        $this->assertSame(100, $chatRow['prompt_tokens']);
        $this->assertSame(50, $chatRow['completion_tokens']);

        $this->assertSame(2, $builderRow['count']);
        $this->assertSame(300, $builderRow['prompt_tokens']);
        $this->assertSame(400, $builderRow['completion_tokens']);
    }

    public function test_index_includes_estimated_cost_from_llm_usage_logs_in_range(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        LlmUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'model' => 'gpt-4o',
            'purpose' => 'roleplay_turn',
            'prompt_tokens' => 1_000_000,
            'cached_tokens' => 0,
            'completion_tokens' => 0,
            'created_at' => now()->subDays(5),
        ]);
        LlmUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'model' => 'gpt-4o',
            'purpose' => 'roleplay_turn',
            'prompt_tokens' => 1_000_000,
            'cached_tokens' => 0,
            'completion_tokens' => 0,
            'created_at' => now()->subDays(45), // outside the default 30-day window
        ]);

        $response = $this->actingAs($admin)->getJson('/api/platform/usage-analytics')->assertOk();

        $row = collect($response->json('organizations'))->firstWhere('organization_id', $organization->id);
        // Only the in-range log counts: 1M cache-miss input @ $2.50/M.
        $this->assertEqualsWithDelta(2.50, $row['estimated_cost_usd'], 0.001);
    }

    public function test_index_includes_total_tokens_summed_across_in_range_logs(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        LlmUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'purpose' => 'chat',
            'prompt_tokens' => 100,
            'cached_tokens' => 40,
            'completion_tokens' => 50,
            'created_at' => now()->subDays(5),
        ]);
        LlmUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'purpose' => 'roleplay_turn',
            'prompt_tokens' => 200,
            'cached_tokens' => 0,
            'completion_tokens' => 300,
            'created_at' => now()->subDays(5),
        ]);
        // Duration-based row — must NOT contribute to total_tokens.
        LlmUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'purpose' => 'transcription_short',
            'prompt_tokens' => null,
            'cached_tokens' => null,
            'completion_tokens' => null,
            'audio_seconds' => 120,
            'created_at' => now()->subDays(5),
        ]);
        // Outside the default 30-day window — must not count.
        LlmUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'purpose' => 'chat',
            'prompt_tokens' => 999,
            'completion_tokens' => 999,
            'created_at' => now()->subDays(45),
        ]);

        $response = $this->actingAs($admin)->getJson('/api/platform/usage-analytics')->assertOk();

        $row = collect($response->json('organizations'))->firstWhere('organization_id', $organization->id);
        // 100+50 (cached_tokens is a subset of prompt_tokens, not additive) + 200+300, audio row excluded.
        $this->assertSame(650, $row['total_tokens']);
    }

    public function test_usage_analytics_is_not_reachable_by_a_leader(): void
    {
        $organization = Organization::factory()->create();
        $leader = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);

        $this->actingAs($leader)->getJson('/api/platform/usage-analytics')->assertForbidden();
    }
}
