<?php

namespace Tests\Feature;

use App\Models\KnowledgeCategory;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * POST /api/retrieve (docs/prd.md §10/§13, docs/adr.md ADR-023 #6/#8/#10).
 * Real pgvector `<=>` ranking only ever runs on pgsql (guard in
 * RetrievalController, same carve-out as KnowledgeItemController::similar())
 * — these tests exercise validation, gatekeeper layer 3's sqlite fallback,
 * org isolation, scope/category filtering, and the sufficiency-threshold
 * wiring, all against the sqlite dummy-distance fallback. Real ranking
 * quality needs a manual real-Postgres check, same as pg_trgm's precedent.
 */
class RetrievalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'api.openai.com/*' => Http::response([
                'data' => [['embedding' => array_fill(0, 1536, 0.1)]],
            ]),
        ]);

        config(['services.openai.key' => 'test-key']);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    private function publishedItemWithChunk(Organization $organization, array $itemOverrides = [], array $versionOverrides = [], array $chunkOverrides = []): KnowledgeItem
    {
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
        $item = KnowledgeItem::factory()->create(array_merge([
            'organization_id' => $organization->id,
            'status' => 'published',
            'created_by' => $leader->id,
        ], $itemOverrides));
        $version = KnowledgeVersion::factory()->create(array_merge([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'created_by' => $leader->id,
        ], $versionOverrides));
        $item->update(['current_version_id' => $version->id]);
        // is_official_fact defaults to the version's own — mirrors what
        // KnowledgeChunkingService actually does at chunk-creation time.
        KnowledgeChunk::factory()->create(array_merge([
            'organization_id' => $organization->id,
            'knowledge_version_id' => $version->id,
            'is_official_fact' => $version->is_official_fact,
        ], $chunkOverrides));

        return $item->fresh();
    }

    public function test_query_is_required(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', [])
            ->assertStatus(422);
    }

    public function test_agent_can_call_retrieve_not_just_leader(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'How does claims processing work?'])
            ->assertOk();
    }

    public function test_no_knowledge_at_all_returns_empty_chunks(): void
    {
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'How does claims processing work?'])
            ->assertOk();

        // assertJson() is subset matching — 'chunks' => [] would match any
        // response, so emptiness needs its own count assertion.
        $response->assertJsonPath('gatekeeper_match', false);
        $response->assertJsonCount(0, 'chunks');
    }

    public function test_a_near_matching_question_variation_short_circuits_to_the_gatekeeper_response(): void
    {
        $organization = Organization::factory()->create();
        $this->publishedItemWithChunk($organization, versionOverrides: [
            'question_variations' => "How long does a claim take?\nWhat's the claim turnaround time?",
            'customer_response_example' => 'Claims are usually settled within 14 working days.',
        ]);

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'How long does a claim take?'])
            ->assertOk();

        $response->assertJson([
            'gatekeeper_match' => true,
            'customer_response_example' => 'Claims are usually settled within 14 working days.',
        ]);
        // Zero-cost per ADR-012 — no embedding call reached.
        Http::assertNothingSent();
    }

    public function test_an_unrelated_query_does_not_trigger_the_gatekeeper_and_falls_through_to_retrieval(): void
    {
        $organization = Organization::factory()->create();
        $this->publishedItemWithChunk($organization, versionOverrides: [
            'question_variations' => 'How long does a claim take?',
            'customer_response_example' => 'Claims are usually settled within 14 working days.',
        ]);

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'What is the minimum entry age for this product?'])
            ->assertOk();

        $response->assertJsonPath('gatekeeper_match', false);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.openai.com'));
    }

    public function test_chunks_from_another_organization_are_never_returned(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $this->publishedItemWithChunk($orgB, versionOverrides: ['question_variations' => null, 'customer_response_example' => null]);

        $response = $this->actingAs($this->agent($orgA))
            ->postJson('/api/retrieve', ['query' => 'Anything at all'])
            ->assertOk();

        $response->assertJsonCount(0, 'chunks');
    }

    public function test_chunks_are_returned_with_expected_shape(): void
    {
        $organization = Organization::factory()->create();
        $item = $this->publishedItemWithChunk(
            $organization,
            versionOverrides: ['question_variations' => null, 'customer_response_example' => null, 'is_official_fact' => true],
            chunkOverrides: ['content' => 'The premium is calculated based on age and coverage amount.'],
        );

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'How is the premium calculated?'])
            ->assertOk();

        $response->assertJsonPath('chunks.0.content', 'The premium is calculated based on age and coverage amount.');
        $response->assertJsonPath('chunks.0.is_official_fact', true);
        $response->assertJsonPath('chunks.0.knowledge_version_id', $item->current_version_id);
        // docs/adr.md ADR-080 #3 — the chunk's own PK, needed to re-fetch it
        // by id when an agent picks a disambiguation option.
        $response->assertJsonStructure(['chunks' => [['id', 'chunk_source_field', 'chunk_index', 'similarity_score']]]);
    }

    public function test_scope_product_only_returns_chunks_for_that_product(): void
    {
        $organization = Organization::factory()->create();
        $productA = Product::factory()->create(['organization_id' => $organization->id]);
        $productB = Product::factory()->create(['organization_id' => $organization->id]);
        $this->publishedItemWithChunk($organization, itemOverrides: ['product_id' => $productA->id], versionOverrides: ['question_variations' => null, 'customer_response_example' => null], chunkOverrides: ['content' => 'Product A fact']);
        $this->publishedItemWithChunk($organization, itemOverrides: ['product_id' => $productB->id], versionOverrides: ['question_variations' => null, 'customer_response_example' => null], chunkOverrides: ['content' => 'Product B fact']);

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'fact', 'scope' => 'product', 'product_id' => $productA->id])
            ->assertOk();

        $contents = collect($response->json('chunks'))->pluck('content');
        $this->assertTrue($contents->contains('Product A fact'));
        $this->assertFalse($contents->contains('Product B fact'));
    }

    public function test_scope_product_requires_a_product_id(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'anything', 'scope' => 'product'])
            ->assertStatus(422);
    }

    public function test_scope_general_only_returns_chunks_with_no_product(): void
    {
        $organization = Organization::factory()->create();
        $product = Product::factory()->create(['organization_id' => $organization->id]);
        $this->publishedItemWithChunk($organization, itemOverrides: ['product_id' => $product->id], versionOverrides: ['question_variations' => null, 'customer_response_example' => null], chunkOverrides: ['content' => 'Product-specific fact']);
        $this->publishedItemWithChunk($organization, itemOverrides: ['product_id' => null], versionOverrides: ['question_variations' => null, 'customer_response_example' => null], chunkOverrides: ['content' => 'General fact']);

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'fact', 'scope' => 'general'])
            ->assertOk();

        $contents = collect($response->json('chunks'))->pluck('content');
        $this->assertTrue($contents->contains('General fact'));
        $this->assertFalse($contents->contains('Product-specific fact'));
    }

    public function test_category_id_filters_chunks_to_that_category(): void
    {
        $organization = Organization::factory()->create();
        $categoryA = KnowledgeCategory::factory()->create(['organization_id' => $organization->id]);
        $categoryB = KnowledgeCategory::factory()->create(['organization_id' => $organization->id]);
        $this->publishedItemWithChunk($organization, itemOverrides: ['category_id' => $categoryA->id], versionOverrides: ['question_variations' => null, 'customer_response_example' => null], chunkOverrides: ['content' => 'Category A fact']);
        $this->publishedItemWithChunk($organization, itemOverrides: ['category_id' => $categoryB->id], versionOverrides: ['question_variations' => null, 'customer_response_example' => null], chunkOverrides: ['content' => 'Category B fact']);

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'fact', 'category_id' => $categoryA->id])
            ->assertOk();

        $contents = collect($response->json('chunks'))->pluck('content');
        $this->assertTrue($contents->contains('Category A fact'));
        $this->assertFalse($contents->contains('Category B fact'));
    }

    /**
     * ADR-023 #5 — a chunk exists only while its version is published AND
     * current. Retrieval used to infer that invariant from chunk presence; it
     * has to assert it, because chunk creation is a queued job with no
     * publish-state guard while chunk deletion is an immediate controller
     * action, so a publish→unpublish race leaves rows behind.
     */
    public function test_chunks_of_an_item_that_is_no_longer_published_are_not_retrievable(): void
    {
        $organization = Organization::factory()->create();
        $item = $this->publishedItemWithChunk(
            $organization,
            versionOverrides: ['question_variations' => null, 'customer_response_example' => null],
            chunkOverrides: ['content' => 'Unpublished leftover fact'],
        );
        // The race: the status moved back, the chunk rows outlived it.
        $item->update(['status' => 'draft']);

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'leftover fact'])
            ->assertOk();

        $response->assertJsonCount(0, 'chunks');
    }

    public function test_chunks_of_a_superseded_version_are_not_retrievable(): void
    {
        $organization = Organization::factory()->create();
        $item = $this->publishedItemWithChunk(
            $organization,
            versionOverrides: ['question_variations' => null, 'customer_response_example' => null],
            chunkOverrides: ['content' => 'Superseded version fact'],
        );

        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
        $newerVersion = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'created_by' => $leader->id,
            'version_number' => 2,
            'question_variations' => null,
            'customer_response_example' => null,
        ]);
        // current_version_id moved on, but the old version's chunks have not
        // been swept yet — the shape the publish path briefly has.
        $item->update(['current_version_id' => $newerVersion->id]);

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'superseded fact'])
            ->assertOk();

        $response->assertJsonCount(0, 'chunks');
    }

    public function test_chunks_of_a_soft_deleted_item_are_not_retrievable(): void
    {
        $organization = Organization::factory()->create();
        $item = $this->publishedItemWithChunk(
            $organization,
            versionOverrides: ['question_variations' => null, 'customer_response_example' => null],
            chunkOverrides: ['content' => 'Deleted item fact'],
        );
        $item->delete();

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'deleted fact'])
            ->assertOk();

        $response->assertJsonCount(0, 'chunks');
    }

    /**
     * Gatekeeper parity: it already filters status and current version, but
     * not a soft-deleted item — which would serve a canned customer response
     * from retired content without even an embedding call.
     */
    public function test_gatekeeper_does_not_match_a_query_variation_of_a_soft_deleted_item(): void
    {
        $organization = Organization::factory()->create();
        $item = $this->publishedItemWithChunk($organization, versionOverrides: [
            'question_variations' => 'How long does a claim take?',
            'customer_response_example' => 'Claims are usually settled within 14 working days.',
        ]);
        $item->delete();

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'How long does a claim take?'])
            ->assertOk();

        $response->assertJsonPath('gatekeeper_match', false);
        $response->assertJsonCount(0, 'chunks');
    }
}
