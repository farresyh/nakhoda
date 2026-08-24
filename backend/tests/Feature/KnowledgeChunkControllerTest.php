<?php

namespace Tests\Feature;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/knowledge-chunks/{id} (docs/adr.md ADR-080 #3) — backs the
 * "agent picked a disambiguation option" flow. completion.ts never trusts
 * client-echoed chunk content, so it re-fetches the chosen chunk here by id.
 */
class KnowledgeChunkControllerTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function chunkFor(Organization $organization, array $chunkOverrides = []): KnowledgeChunk
    {
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
        $item = KnowledgeItem::factory()->create(['organization_id' => $organization->id, 'status' => 'published', 'created_by' => $leader->id]);
        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization->id, 'knowledge_item_id' => $item->id, 'created_by' => $leader->id]);
        $item->update(['current_version_id' => $version->id]);

        return KnowledgeChunk::factory()->create(array_merge([
            'organization_id' => $organization->id,
            'knowledge_version_id' => $version->id,
            'content' => 'The minimum entry age for this product is 18.',
        ], $chunkOverrides));
    }

    public function test_agent_can_fetch_a_chunk_from_their_own_organization(): void
    {
        $organization = Organization::factory()->create();
        $chunk = $this->chunkFor($organization);

        $response = $this->actingAs($this->agent($organization))
            ->getJson("/api/knowledge-chunks/{$chunk->id}")
            ->assertOk();

        $response->assertJsonPath('chunk.id', $chunk->id);
        $response->assertJsonPath('chunk.content', 'The minimum entry age for this product is 18.');
    }

    public function test_agent_cannot_fetch_a_chunk_from_another_unrelated_organization(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $chunk = $this->chunkFor($orgB);

        $this->actingAs($this->agent($orgA))
            ->getJson("/api/knowledge-chunks/{$chunk->id}")
            ->assertStatus(404);
    }

    public function test_agent_can_fetch_a_chunk_from_a_knowledge_sharing_group_sibling_organization(): void
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $orgA = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $orgB = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $chunk = $this->chunkFor($orgB);

        $this->actingAs($this->agent($orgA))
            ->getJson("/api/knowledge-chunks/{$chunk->id}")
            ->assertOk()
            ->assertJsonPath('chunk.id', $chunk->id);
    }

    public function test_returns_404_for_a_nonexistent_chunk(): void
    {
        $organization = Organization::factory()->create();

        $this->actingAs($this->agent($organization))
            ->getJson('/api/knowledge-chunks/999999')
            ->assertStatus(404);
    }

    public function test_requires_authentication(): void
    {
        $organization = Organization::factory()->create();
        $chunk = $this->chunkFor($organization);

        $this->getJson("/api/knowledge-chunks/{$chunk->id}")
            ->assertStatus(401);
    }
}
