<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 4 (docs/adr.md ADR-035, build order) — AI Knowledge Builder's
 * backend reuse: conversations.mode plumbing on the existing
 * ConversationController, and KnowledgeItemController::store() accepting
 * creation_method/source_conversation_id. The actual draft-generation LLM
 * orchestration lives in Next.js (/llm/knowledge-builder-turn,
 * /llm/knowledge-builder-draft), untested here (no LLM call in PHPUnit).
 */
class KnowledgeBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    public function test_leader_can_start_a_knowledge_builder_conversation(): void
    {
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->leader($organization))
            ->postJson('/api/conversations', ['mode' => 'knowledge_builder'])
            ->assertCreated();

        $response->assertJson(['conversation' => ['mode' => 'knowledge_builder']]);
    }

    public function test_default_conversation_mode_is_still_knowledge_assistant(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $this->actingAs($leader)
            ->postJson('/api/conversations')
            ->assertCreated()
            ->assertJson(['conversation' => ['mode' => 'knowledge_assistant']]);
    }

    public function test_chat_history_index_excludes_knowledge_builder_conversations(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_builder']);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_assistant']);

        $response = $this->actingAs($leader)->getJson('/api/conversations')->assertOk();

        $modes = collect($response->json('conversations.data'))->pluck('mode')->unique()->all();
        $this->assertSame(['knowledge_assistant'], $modes);
    }

    public function test_knowledge_item_store_accepts_ai_knowledge_builder_creation_method_and_source_conversation(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $conversation = Conversation::factory()->create([
            'organization_id' => $organization->id, 'agent_id' => $leader->id, 'mode' => 'knowledge_builder',
        ]);

        $response = $this->actingAs($leader)
            ->postJson('/api/leader/knowledge-items', [
                'title' => 'Free-look Period Explained',
                'approved_content' => 'Customers have 15 days to cancel...',
                'creation_method' => 'ai_knowledge_builder',
                'source_conversation_id' => $conversation->id,
            ])
            ->assertCreated();

        $itemId = $response->json('knowledge_item.id');
        $version = KnowledgeItem::find($itemId)->currentVersion ?? KnowledgeItem::find($itemId)->pendingVersion() ?? KnowledgeVersion::where('knowledge_item_id', $itemId)->first();
        $this->assertSame('ai_knowledge_builder', $version->creation_method);
        $this->assertSame($conversation->id, $version->source_conversation_id);
    }

    public function test_knowledge_item_store_rejects_a_source_conversation_from_another_org(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);
        $foreignConversation = Conversation::factory()->create([
            'organization_id' => $orgB->id, 'agent_id' => $this->leader($orgB)->id,
        ]);

        $this->actingAs($leaderA)
            ->postJson('/api/leader/knowledge-items', [
                'title' => 'x',
                'approved_content' => 'y',
                'source_conversation_id' => $foreignConversation->id,
            ])
            ->assertStatus(422);
    }

    public function test_knowledge_item_store_still_defaults_to_manual_creation_method(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $response = $this->actingAs($leader)
            ->postJson('/api/leader/knowledge-items', ['title' => 'x', 'approved_content' => 'y'])
            ->assertCreated();

        $itemId = $response->json('knowledge_item.id');
        $version = KnowledgeVersion::where('knowledge_item_id', $itemId)->first();
        $this->assertSame('manual', $version->creation_method);
        $this->assertNull($version->source_conversation_id);
    }
}
