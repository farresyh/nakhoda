<?php

namespace Tests\Feature;

use App\Models\KnowledgeCategory;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * docs/adr.md ADR-030 — cross-org knowledge sharing groups. Whitelisted
 * call-sites only (KnowledgeItemController::index, ProductController::index,
 * KnowledgeCategoryController::index, RetrievalController::retrieve);
 * OrganizationScope itself is never touched, confirmed here by checking
 * write paths (route-model-bound update()) stay 404 for a non-owning org
 * even inside the same group.
 */
class KnowledgeSharingGroupTest extends TestCase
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

    private function groupedOrgs(): array
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $orgA = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $orgB = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);

        return [$orgA, $orgB];
    }

    public function test_sharing_group_siblings_helper_returns_other_org_ids_in_same_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();

        $siblings = Organization::sharingGroupSiblingIds($orgA->id);

        $this->assertSame([$orgB->id], $siblings);
    }

    public function test_sharing_group_siblings_helper_returns_empty_for_ungrouped_org(): void
    {
        $organization = Organization::factory()->create();

        $this->assertSame([], Organization::sharingGroupSiblingIds($organization->id));
    }

    private function knowledgeItem(Organization $organization, string $status): KnowledgeItem
    {
        $leader = $this->leader($organization);
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'status' => $status,
            'created_by' => $leader->id,
        ]);

        if ($status === 'published') {
            $version = KnowledgeVersion::factory()->create([
                'organization_id' => $organization->id,
                'knowledge_item_id' => $item->id,
                'created_by' => $leader->id,
            ]);
            $item->update(['current_version_id' => $version->id]);
        }

        return $item->fresh();
    }

    public function test_knowledge_item_index_includes_published_items_from_sibling_org_in_same_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $ownItem = $this->knowledgeItem($orgA, 'draft');
        $sharedItem = $this->knowledgeItem($orgB, 'published');

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/knowledge-items')
            ->assertOk();

        $ids = collect($response->json('knowledge_items.data'))->pluck('id');
        $this->assertTrue($ids->contains($ownItem->id));
        $this->assertTrue($ids->contains($sharedItem->id));
    }

    public function test_knowledge_item_index_excludes_draft_items_from_sibling_org(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $draftInOtherOrg = $this->knowledgeItem($orgB, 'draft');

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/knowledge-items')
            ->assertOk();

        $ids = collect($response->json('knowledge_items.data'))->pluck('id');
        $this->assertFalse($ids->contains($draftInOtherOrg->id));
    }

    public function test_knowledge_item_index_excludes_items_from_org_outside_the_group(): void
    {
        [$orgA] = $this->groupedOrgs();
        $outsider = Organization::factory()->create();
        $outsiderItem = $this->knowledgeItem($outsider, 'published');

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/knowledge-items')
            ->assertOk();

        $ids = collect($response->json('knowledge_items.data'))->pluck('id');
        $this->assertFalse($ids->contains($outsiderItem->id));
    }

    public function test_leader_cannot_edit_a_shared_item_owned_by_another_org(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $sharedItem = $this->knowledgeItem($orgB, 'published');

        $this->actingAs($this->leader($orgA))
            ->putJson("/api/leader/knowledge-items/{$sharedItem->id}", ['title' => 'Hijacked'])
            ->assertNotFound();
    }

    public function test_product_index_includes_only_active_products_from_sibling_org(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $activeShared = Product::factory()->create(['organization_id' => $orgB->id, 'status' => 'active']);
        $inactiveShared = Product::factory()->create(['organization_id' => $orgB->id, 'status' => 'inactive']);

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/products')
            ->assertOk();

        $ids = collect($response->json('products'))->pluck('id');
        $this->assertTrue($ids->contains($activeShared->id));
        $this->assertFalse($ids->contains($inactiveShared->id));
    }

    public function test_knowledge_category_index_includes_only_active_categories_from_sibling_org(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $activeShared = KnowledgeCategory::factory()->create(['organization_id' => $orgB->id, 'status' => 'active']);
        $inactiveShared = KnowledgeCategory::factory()->create(['organization_id' => $orgB->id, 'status' => 'inactive']);

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/knowledge-categories')
            ->assertOk();

        $ids = collect($response->json('knowledge_categories'))->pluck('id');
        $this->assertTrue($ids->contains($activeShared->id));
        $this->assertFalse($ids->contains($inactiveShared->id));
    }

    private function publishedItemWithChunk(Organization $organization, array $versionOverrides = []): KnowledgeItem
    {
        $leader = $this->leader($organization);
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'status' => 'published',
            'created_by' => $leader->id,
        ]);
        $version = KnowledgeVersion::factory()->create(array_merge([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'created_by' => $leader->id,
        ], $versionOverrides));
        $item->update(['current_version_id' => $version->id]);
        KnowledgeChunk::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_version_id' => $version->id,
            'is_official_fact' => $version->is_official_fact,
        ]);

        return $item->fresh();
    }

    public function test_retrieve_includes_chunks_from_sibling_org_in_same_group(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response([
                'data' => [['embedding' => array_fill(0, 1536, 0.1)]],
            ]),
        ]);
        config(['services.openai.key' => 'test-key']);

        [$orgA, $orgB] = $this->groupedOrgs();
        $sharedItem = $this->publishedItemWithChunk($orgB);
        $agent = User::factory()->create(['organization_id' => $orgA->id, 'role' => 'agent', 'status' => 'active']);

        $response = $this->actingAs($agent)
            ->postJson('/api/retrieve', ['query' => 'unrelated phrasing that skips the gatekeeper match'])
            ->assertOk();

        $versionIds = collect($response->json('chunks'))->pluck('knowledge_version_id');
        $this->assertTrue($versionIds->contains($sharedItem->current_version_id));
    }

    public function test_retrieve_excludes_chunks_from_org_outside_the_group(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response([
                'data' => [['embedding' => array_fill(0, 1536, 0.1)]],
            ]),
        ]);
        config(['services.openai.key' => 'test-key']);

        [$orgA] = $this->groupedOrgs();
        $outsider = Organization::factory()->create();
        $outsiderItem = $this->publishedItemWithChunk($outsider);
        $agent = User::factory()->create(['organization_id' => $orgA->id, 'role' => 'agent', 'status' => 'active']);

        $response = $this->actingAs($agent)
            ->postJson('/api/retrieve', ['query' => 'unrelated phrasing that skips the gatekeeper match'])
            ->assertOk();

        $versionIds = collect($response->json('chunks'))->pluck('knowledge_version_id');
        $this->assertFalse($versionIds->contains($outsiderItem->current_version_id));
    }

    public function test_gatekeeper_match_spans_sibling_org_in_same_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $this->publishedItemWithChunk($orgB, [
            'question_variations' => "How long does a claim take?",
            'customer_response_example' => 'Claims are settled within 14 working days.',
        ]);
        $agent = User::factory()->create(['organization_id' => $orgA->id, 'role' => 'agent', 'status' => 'active']);

        $response = $this->actingAs($agent)
            ->postJson('/api/retrieve', ['query' => 'How long does a claim take?'])
            ->assertOk();

        $response->assertJson([
            'gatekeeper_match' => true,
            'sufficient' => true,
            'customer_response_example' => 'Claims are settled within 14 working days.',
        ]);
    }
}
