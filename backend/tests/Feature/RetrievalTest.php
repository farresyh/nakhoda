<?php

namespace Tests\Feature;

use App\Models\KnowledgeCategory;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Product;
use App\Models\SystemSetting;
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

    public function test_no_knowledge_at_all_is_insufficient(): void
    {
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'How does claims processing work?'])
            ->assertOk();

        $response->assertJson(['gatekeeper_match' => false, 'sufficient' => false, 'chunks' => []]);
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
            'sufficient' => true,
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

        $response->assertJson(['sufficient' => false, 'chunks' => []]);
    }

    public function test_sufficient_chunks_are_returned_with_expected_shape(): void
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

        $response->assertJsonPath('sufficient', true);
        $response->assertJsonPath('chunks.0.content', 'The premium is calculated based on age and coverage amount.');
        $response->assertJsonPath('chunks.0.is_official_fact', true);
        $response->assertJsonPath('chunks.0.knowledge_version_id', $item->current_version_id);
        $response->assertJsonStructure(['chunks' => [['chunk_source_field', 'chunk_index', 'similarity_score']]]);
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

    public function test_a_configured_threshold_higher_than_the_match_makes_it_insufficient(): void
    {
        $organization = Organization::factory()->create();
        $this->publishedItemWithChunk($organization, versionOverrides: ['question_variations' => null, 'customer_response_example' => null]);
        // sqlite fallback always scores a dummy distance of 0.1 (similarity
        // 0.9) — a threshold above that should flip sufficient to false.
        SystemSetting::factory()->create(['organization_id' => $organization->id, 'retrieval_similarity_threshold' => 0.95]);

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/retrieve', ['query' => 'anything'])
            ->assertOk();

        $response->assertJsonPath('sufficient', false);
    }
}
