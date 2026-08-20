<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Organization;
use App\Models\RoleplayScenario;
use App\Models\RoleplayTrainingType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-071 — Scenario Builder's backend reuse: conversations.mode
 * gains 'scenario_builder' (leader-only, same guard shape as
 * ADR-035's knowledge_builder), and RoleplayScenarioController::store()
 * accepts creation_method/source_conversation_id, defaulting status to
 * 'inactive' only for creation_method=ai_scenario_builder. The actual
 * draft-generation LLM orchestration lives in Next.js
 * (/llm/scenario-builder-turn, /llm/scenario-builder-draft), untested here
 * (no LLM call in PHPUnit) — mirrors KnowledgeBuilderTest's split exactly.
 */
class ScenarioBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function payload(RoleplayTrainingType $trainingType): array
    {
        return [
            'training_type_id' => $trainingType->id,
            'product_id' => null,
            'title' => 'Skeptical renewal customer',
            'customer_personality' => 'skeptical',
            'difficulty' => 'medium',
            'situation_brief' => 'Customer is comparing renewal price against a competitor.',
        ];
    }

    public function test_leader_can_start_a_scenario_builder_conversation(): void
    {
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->leader($organization))
            ->postJson('/api/conversations', ['mode' => 'scenario_builder'])
            ->assertCreated();

        $response->assertJson(['conversation' => ['mode' => 'scenario_builder']]);
    }

    public function test_agent_cannot_start_a_scenario_builder_conversation(): void
    {
        $organization = Organization::factory()->create();

        $this->actingAs($this->agent($organization))
            ->postJson('/api/conversations', ['mode' => 'scenario_builder'])
            ->assertStatus(403);
    }

    public function test_ai_scenario_builder_creation_defaults_status_to_inactive(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $trainingType = RoleplayTrainingType::factory()->create(['organization_id' => $organization->id]);
        $conversation = Conversation::factory()->create([
            'organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'scenario_builder',
        ]);

        $response = $this->actingAs($leader)
            ->postJson('/api/roleplay-scenarios', $this->payload($trainingType) + [
                'creation_method' => 'ai_scenario_builder',
                'source_conversation_id' => $conversation->id,
            ])
            ->assertCreated();

        $scenario = RoleplayScenario::find($response->json('roleplay_scenario.id'));
        $this->assertSame('inactive', $scenario->status);
        $this->assertSame('ai_scenario_builder', $scenario->creation_method);
        $this->assertSame($conversation->id, $scenario->source_conversation_id);
        $this->assertNull($scenario->created_by, 'leader-authored, still shared like every other leader create');
    }

    public function test_manual_creation_still_defaults_to_active_and_manual(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $trainingType = RoleplayTrainingType::factory()->create(['organization_id' => $organization->id]);

        $response = $this->actingAs($leader)
            ->postJson('/api/roleplay-scenarios', $this->payload($trainingType))
            ->assertCreated();

        $scenario = RoleplayScenario::find($response->json('roleplay_scenario.id'));
        $this->assertSame('active', $scenario->status);
        $this->assertSame('manual', $scenario->creation_method);
        $this->assertNull($scenario->source_conversation_id);
    }

    public function test_roleplay_scenario_store_rejects_a_source_conversation_from_another_org(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);
        $trainingType = RoleplayTrainingType::factory()->create(['organization_id' => $orgA->id]);
        $foreignConversation = Conversation::factory()->create([
            'organization_id' => $orgB->id, 'agent_id' => $this->leader($orgB)->id,
        ]);

        $this->actingAs($leaderA)
            ->postJson('/api/roleplay-scenarios', $this->payload($trainingType) + [
                'source_conversation_id' => $foreignConversation->id,
            ])
            ->assertStatus(422);
    }
}
