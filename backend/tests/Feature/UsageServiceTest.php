<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\RecordingAnalysis;
use App\Models\RoleplaySession;
use App\Models\User;
use App\Services\UsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 1 (docs/adr.md ADR-032, build order) — UsageService's derived
 * COUNT() logic and the GET /api/usage/check contract. Enforcement wiring
 * (completion.ts, RoleplaySessionController) is slice 2, not tested here.
 */
class UsageServiceTest extends TestCase
{
    use RefreshDatabase;

    private function orgWithLimits(array $overrides = []): Organization
    {
        return Organization::factory()->create(array_merge([
            'monthly_message_quota' => 10,
            'monthly_roleplay_quota' => 4,
        ], $overrides));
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

    public function test_pool_status_is_ok_below_80_percent(): void
    {
        $organization = $this->orgWithLimits();
        $agent = $this->agent($organization);
        $this->answeredMessage($organization, $agent);

        $status = app(UsageService::class)->poolStatus($organization, 'chat');

        $this->assertSame(['pool' => 'chat', 'used' => 1, 'limit' => 10, 'status' => 'ok'], $status);
    }

    public function test_pool_status_is_warning_at_80_percent(): void
    {
        $organization = $this->orgWithLimits();
        $agent = $this->agent($organization);
        for ($i = 0; $i < 8; $i++) {
            $this->answeredMessage($organization, $agent);
        }

        $status = app(UsageService::class)->poolStatus($organization, 'chat');

        $this->assertSame('warning', $status['status']);
    }

    public function test_pool_status_is_blocked_at_100_percent(): void
    {
        $organization = $this->orgWithLimits();
        $agent = $this->agent($organization);
        for ($i = 0; $i < 10; $i++) {
            $this->answeredMessage($organization, $agent);
        }

        $status = app(UsageService::class)->poolStatus($organization, 'chat');

        $this->assertSame('blocked', $status['status']);
    }

    public function test_only_answered_messages_count_toward_chat_quota(): void
    {
        $organization = $this->orgWithLimits();
        $agent = $this->agent($organization);
        // ADR-029 #7 / ADR-032 — none of these are a real LLM turn.
        foreach (['gatekeeper_match', 'canned', 'blocked', 'insufficient', 'in_progress'] as $status) {
            $this->answeredMessage($organization, $agent, ['response_status' => $status]);
        }
        // A user-role message is never counted regardless of status.
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'agent',
            'response_status' => null,
        ]);

        $this->assertSame(0, app(UsageService::class)->orgUsageThisMonth($organization, 'chat'));

        $this->answeredMessage($organization, $agent);
        $this->assertSame(1, app(UsageService::class)->orgUsageThisMonth($organization, 'chat'));
    }

    public function test_messages_from_a_previous_calendar_month_are_excluded(): void
    {
        $organization = $this->orgWithLimits();
        $agent = $this->agent($organization);
        $this->answeredMessage($organization, $agent, ['created_at' => now()->subMonth()]);

        $this->assertSame(0, app(UsageService::class)->orgUsageThisMonth($organization, 'chat'));
    }

    public function test_roleplay_pool_counts_sessions_created_not_turns(): void
    {
        $organization = $this->orgWithLimits();
        $agent = $this->agent($organization);
        RoleplaySession::factory()->count(3)->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
        ]);

        $status = app(UsageService::class)->poolStatus($organization, 'roleplay');

        $this->assertSame(3, $status['used']);
        $this->assertSame(4, $status['limit']);
        $this->assertSame('ok', $status['status']);
    }

    public function test_roleplay_pool_also_counts_recording_analyses(): void
    {
        // docs/adr.md ADR-040 #12 — "Analyze a Recording" folds into the
        // same roleplay pool, no third quota dimension.
        $organization = $this->orgWithLimits();
        $agent = $this->agent($organization);
        RoleplaySession::factory()->count(2)->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        RecordingAnalysis::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $usage = app(UsageService::class);
        $this->assertSame(3, $usage->orgUsageThisMonth($organization, 'roleplay'));
        $this->assertSame(3, $usage->agentUsageThisMonth($organization, 'roleplay', $agent->id));
    }

    public function test_agent_breakdown_is_scoped_per_agent_and_per_pool(): void
    {
        $organization = $this->orgWithLimits();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);
        $this->answeredMessage($organization, $agentA);
        $this->answeredMessage($organization, $agentA);
        $this->answeredMessage($organization, $agentB);
        RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agentB->id]);

        $usage = app(UsageService::class);
        $this->assertSame(2, $usage->agentUsageThisMonth($organization, 'chat', $agentA->id));
        $this->assertSame(1, $usage->agentUsageThisMonth($organization, 'chat', $agentB->id));
        $this->assertSame(0, $usage->agentUsageThisMonth($organization, 'roleplay', $agentA->id));
        $this->assertSame(1, $usage->agentUsageThisMonth($organization, 'roleplay', $agentB->id));
    }

    public function test_is_bypassed_is_false_since_llm_mode_column_does_not_exist_yet(): void
    {
        // docs/adr.md ADR-004 Consequence #6 — organizations.llm_mode is
        // Phase 8 scope. No org can be BYOK yet.
        $organization = $this->orgWithLimits();

        $this->assertFalse(app(UsageService::class)->isBypassed($organization));
    }

    public function test_usage_check_endpoint_returns_computed_status(): void
    {
        $organization = $this->orgWithLimits(['monthly_message_quota' => 2]);
        $agent = $this->agent($organization);
        $this->answeredMessage($organization, $agent);
        $this->answeredMessage($organization, $agent);

        $response = $this->actingAs($agent)->getJson('/api/usage/check?pool=chat')->assertOk();

        $response->assertJson(['pool' => 'chat', 'used' => 2, 'limit' => 2, 'status' => 'blocked', 'bypassed' => false]);
    }

    public function test_usage_check_rejects_an_invalid_pool(): void
    {
        $organization = $this->orgWithLimits();
        $agent = $this->agent($organization);

        $this->actingAs($agent)->getJson('/api/usage/check?pool=video')->assertStatus(422);
    }

    public function test_leader_usage_page_returns_both_pools_with_per_user_breakdown(): void
    {
        $organization = $this->orgWithLimits(['monthly_message_quota' => 10, 'monthly_roleplay_quota' => 4]);
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
        $agent = $this->agent($organization);
        $this->answeredMessage($organization, $agent);
        $this->answeredMessage($organization, $agent);

        $response = $this->actingAs($leader)->getJson('/api/leader/usage')->assertOk();

        $response->assertJsonPath('pools.chat.used', 2);
        $response->assertJsonPath('pools.chat.limit', 10);
        $response->assertJsonPath('pools.roleplay.used', 0);
        $response->assertJsonStructure(['reset_at', 'tier', 'bypassed']);

        $chatUsers = collect($response->json('pools.chat.users'));
        $this->assertCount(2, $chatUsers, 'breakdown must include the leader as well as the agent');
        $this->assertSame(2, $chatUsers->firstWhere('agent_id', $agent->id)['used']);
        $this->assertSame('agent', $chatUsers->firstWhere('agent_id', $agent->id)['role']);
        $this->assertSame('leader', $chatUsers->firstWhere('agent_id', $leader->id)['role']);
    }

    public function test_leader_own_usage_is_included_in_the_breakdown_and_the_org_pool(): void
    {
        $organization = $this->orgWithLimits(['monthly_message_quota' => 10]);
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
        $this->answeredMessage($organization, $leader);

        $usage = app(UsageService::class);
        $this->assertSame(1, $usage->orgUsageThisMonth($organization, 'chat'));
        $this->assertSame(1, $usage->agentUsageThisMonth($organization, 'chat', $leader->id));

        $breakdown = $usage->userBreakdown($organization, 'chat');
        $this->assertSame(1, $breakdown->firstWhere('agent_id', $leader->id)['used']);
    }

    public function test_leader_usage_page_is_not_reachable_by_an_agent(): void
    {
        $organization = $this->orgWithLimits();
        $agent = $this->agent($organization);

        $this->actingAs($agent)->getJson('/api/leader/usage')->assertForbidden();
    }
}
