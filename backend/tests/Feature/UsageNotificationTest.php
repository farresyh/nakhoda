<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use App\Services\UsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 4 (docs/adr.md ADR-032 #4) — the org-level 80% warning and
 * per-agent 40% fair-use alert, both fired as a side effect of
 * evaluateAndNotify() (called from GET /api/usage/check and the roleplay
 * quota check), both deduped against `notifications` by calendar month —
 * no new column.
 */
class UsageNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function orgWithLimits(array $overrides = []): Organization
    {
        return Organization::factory()->create(array_merge(['monthly_message_quota' => 10], $overrides));
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function answeredMessages(Organization $organization, User $agent, int $count): void
    {
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        for ($i = 0; $i < $count; $i++) {
            Message::factory()->create([
                'organization_id' => $organization->id,
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'response_status' => 'answered',
            ]);
        }
    }

    public function test_leader_is_notified_once_the_org_pool_crosses_80_percent(): void
    {
        $organization = $this->orgWithLimits();
        $leader = $this->leader($organization);
        $agent = $this->agent($organization);
        $this->answeredMessages($organization, $agent, 8);

        app(UsageService::class)->evaluateAndNotify($organization, 'chat', $agent);

        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'user_id' => $leader->id,
            'type' => 'quota_warning',
        ]);
    }

    public function test_org_threshold_notification_is_not_duplicated_within_the_same_month(): void
    {
        $organization = $this->orgWithLimits();
        $this->leader($organization);
        $agent = $this->agent($organization);
        $this->answeredMessages($organization, $agent, 8);

        $usage = app(UsageService::class);
        $usage->evaluateAndNotify($organization, 'chat', $agent);
        $usage->evaluateAndNotify($organization, 'chat', $agent);
        $usage->evaluateAndNotify($organization, 'chat', $agent);

        $this->assertSame(
            1,
            Notification::where('organization_id', $organization->id)->where('type', 'quota_warning')->count()
        );
    }

    public function test_org_threshold_notification_fires_again_in_a_new_calendar_month(): void
    {
        $organization = $this->orgWithLimits();
        $this->leader($organization);
        $agent = $this->agent($organization);
        $this->answeredMessages($organization, $agent, 8);

        Notification::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $organization->leaders()->first()->id,
            'type' => 'quota_warning',
            'title' => 'Monthly usage running high',
            'link' => '/leader/usage?pool=chat',
            'created_at' => now()->subMonthNoOverflow(),
        ]);

        app(UsageService::class)->evaluateAndNotify($organization, 'chat', $agent);

        $this->assertSame(
            2,
            Notification::where('organization_id', $organization->id)->where('type', 'quota_warning')->count()
        );
    }

    public function test_fair_use_alert_fires_when_one_agent_crosses_40_percent_of_the_org_pool(): void
    {
        $organization = $this->orgWithLimits(['monthly_message_quota' => 10]);
        $leader = $this->leader($organization);
        $heavyAgent = $this->agent($organization);
        $this->answeredMessages($organization, $heavyAgent, 4); // 40% of 10

        app(UsageService::class)->evaluateAndNotify($organization, 'chat', $heavyAgent);

        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'user_id' => $leader->id,
            'type' => 'fair_use_alert',
            'link' => "/leader/usage?pool=chat&agent={$heavyAgent->id}",
        ]);
    }

    public function test_fair_use_alert_does_not_fire_for_an_agent_below_the_threshold(): void
    {
        $organization = $this->orgWithLimits(['monthly_message_quota' => 10]);
        $this->leader($organization);
        $lightAgent = $this->agent($organization);
        $this->answeredMessages($organization, $lightAgent, 1);

        app(UsageService::class)->evaluateAndNotify($organization, 'chat', $lightAgent);

        $this->assertDatabaseMissing('notifications', ['organization_id' => $organization->id, 'type' => 'fair_use_alert']);
    }

    public function test_fair_use_alerts_are_tracked_independently_per_agent(): void
    {
        $organization = $this->orgWithLimits(['monthly_message_quota' => 10]);
        $this->leader($organization);
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);
        $this->answeredMessages($organization, $agentA, 4);
        $this->answeredMessages($organization, $agentB, 5);

        $usage = app(UsageService::class);
        $usage->evaluateAndNotify($organization, 'chat', $agentA);
        $usage->evaluateAndNotify($organization, 'chat', $agentB);

        $this->assertDatabaseHas('notifications', ['type' => 'fair_use_alert', 'link' => "/leader/usage?pool=chat&agent={$agentA->id}"]);
        $this->assertDatabaseHas('notifications', ['type' => 'fair_use_alert', 'link' => "/leader/usage?pool=chat&agent={$agentB->id}"]);
    }

    public function test_usage_check_endpoint_triggers_evaluate_and_notify(): void
    {
        $organization = $this->orgWithLimits(['monthly_message_quota' => 10]);
        $leader = $this->leader($organization);
        $agent = $this->agent($organization);
        $this->answeredMessages($organization, $agent, 8);

        $this->actingAs($agent)->getJson('/api/usage/check?pool=chat')->assertOk();

        $this->assertDatabaseHas('notifications', ['organization_id' => $organization->id, 'user_id' => $leader->id, 'type' => 'quota_warning']);
    }
}
