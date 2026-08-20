<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\Organization;
use App\Models\RoleplayScenario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ADR-074 — Builder Sessions: `ConversationController::index()`'s `mode`
 * multi-value filter and the "no successful draft yet" exclusion. Ownership
 * scoping (agent_id) and search are already covered by
 * ConversationHistoryTest; this file only exercises what ADR-074 added.
 */
class BuilderSessionsTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    public function test_default_mode_excludes_builder_conversations_unchanged_behaviour(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_assistant']);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_builder']);

        $response = $this->actingAs($leader)->getJson('/api/conversations')->assertOk();

        $this->assertCount(1, $response->json('conversations.data'));
        $this->assertSame('knowledge_assistant', $response->json('conversations.data.0.mode'));
    }

    public function test_knowledge_builder_conversation_without_draft_is_listed(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_builder']);

        $response = $this->actingAs($leader)->getJson('/api/conversations?mode[]=knowledge_builder')->assertOk();

        $this->assertCount(1, $response->json('conversations.data'));
    }

    public function test_knowledge_builder_conversation_with_a_successful_draft_is_excluded(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_builder']);
        KnowledgeVersion::factory()->create(['organization_id' => $organization->id, 'source_conversation_id' => $conversation->id]);

        $response = $this->actingAs($leader)->getJson('/api/conversations?mode[]=knowledge_builder')->assertOk();

        $this->assertCount(0, $response->json('conversations.data'));
    }

    public function test_scenario_builder_conversation_without_draft_is_listed(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'scenario_builder']);

        $response = $this->actingAs($leader)->getJson('/api/conversations?mode[]=scenario_builder')->assertOk();

        $this->assertCount(1, $response->json('conversations.data'));
    }

    public function test_scenario_builder_conversation_with_a_successful_draft_is_excluded(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'scenario_builder']);
        RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'source_conversation_id' => $conversation->id]);

        $response = $this->actingAs($leader)->getJson('/api/conversations?mode[]=scenario_builder')->assertOk();

        $this->assertCount(0, $response->json('conversations.data'));
    }

    public function test_both_builder_modes_can_be_requested_together(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_builder']);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'scenario_builder']);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_assistant']);

        $response = $this->actingAs($leader)
            ->getJson('/api/conversations?mode[]=knowledge_builder&mode[]=scenario_builder')
            ->assertOk();

        $this->assertCount(2, $response->json('conversations.data'));
    }

    public function test_invalid_mode_value_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $this->actingAs($leader)->getJson('/api/conversations?mode[]=not_a_real_mode')->assertUnprocessable();
    }

    public function test_builder_label_is_first_sixty_chars_of_the_first_agent_message(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_builder']);
        $long = str_repeat('a', 100);
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'agent', 'content' => $long]);
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => 'reply']);

        $response = $this->actingAs($leader)->getJson('/api/conversations?mode[]=knowledge_builder')->assertOk();

        $this->assertSame(str_repeat('a', 60), $response->json('conversations.data.0.builder_label'));
    }

    public function test_builder_label_is_null_for_knowledge_assistant_conversations(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_assistant']);
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'agent', 'content' => 'hello']);

        $response = $this->actingAs($leader)->getJson('/api/conversations')->assertOk();

        $this->assertNull($response->json('conversations.data.0.builder_label'));
    }
}
