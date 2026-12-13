<?php

namespace Tests\Feature;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\User;
use App\Services\KnowledgeChunkingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * docs/adr.md ADR-023 #3/#4/#5 — chunk splitting mechanics and the
 * create-fresh-every-time idempotency, never against a real OpenAI call
 * (Http::fake() stubs the embeddings endpoint throughout).
 */
class KnowledgeChunkingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake([
            'api.openai.com/*' => Http::response([
                'data' => [['embedding' => array_fill(0, 1536, 0.1)]],
            ]),
        ]);

        config(['services.openai.key' => 'test-key']);
    }

    private function publishedVersion(array $fields): KnowledgeVersion
    {
        $organization = Organization::factory()->create();
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader']);
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id, 'created_by' => $leader->id, 'status' => 'published',
        ]);
        $version = KnowledgeVersion::factory()->create([
            ...$fields, 'organization_id' => $organization->id, 'knowledge_item_id' => $item->id, 'created_by' => $leader->id,
        ]);
        $item->update(['current_version_id' => $version->id]);

        return $version;
    }

    public function test_short_approved_content_produces_exactly_one_chunk(): void
    {
        $version = $this->publishedVersion([
            'approved_content' => 'A short answer.',
            'question_variations' => null,
            'customer_response_example' => null,
        ]);

        app(KnowledgeChunkingService::class)->rebuildIfServing($version);

        $chunks = $version->chunks()->get();
        $this->assertCount(1, $chunks);
        $this->assertSame('approved_content', $chunks->first()->chunk_source_field);
        $this->assertSame(0, $chunks->first()->chunk_index);
    }

    public function test_long_approved_content_is_split_with_overlap(): void
    {
        // 5,000 chars, well past the ADR-096 600-char target — expect multiple
        // chunks, each overlapping the previous by the configured overlap.
        $content = str_repeat('word ', 1000); // 5,000 chars
        $version = $this->publishedVersion([
            'approved_content' => $content,
            'question_variations' => null,
            'customer_response_example' => null,
        ]);

        app(KnowledgeChunkingService::class)->rebuildIfServing($version);

        $chunks = $version->chunks()->orderBy('chunk_index')->get();
        $this->assertGreaterThan(1, $chunks->count());
        $this->assertTrue($chunks->every(fn ($chunk) => $chunk->chunk_source_field === 'approved_content'));
        $this->assertSame(range(0, $chunks->count() - 1), $chunks->pluck('chunk_index')->toArray());

        // The tail of chunk 0 should reappear at the head of chunk 1 — the overlap.
        $overlapFromChunkZero = mb_substr($chunks[0]->content, -KnowledgeChunkingService::CHUNK_OVERLAP_CHARS);
        $this->assertStringContainsString($overlapFromChunkZero, $chunks[1]->content);
    }

    public function test_question_variations_and_customer_response_example_are_each_exactly_one_chunk_even_when_long(): void
    {
        $version = $this->publishedVersion([
            'approved_content' => 'Short.',
            'question_variations' => str_repeat('How much is the premium? ', 200), // way over the target
            'customer_response_example' => str_repeat('The premium is calculated based on... ', 200),
        ]);

        app(KnowledgeChunkingService::class)->rebuildIfServing($version);

        $variationChunks = $version->chunks()->where('chunk_source_field', 'question_variations')->get();
        $exampleChunks = $version->chunks()->where('chunk_source_field', 'customer_response_example')->get();

        $this->assertCount(1, $variationChunks);
        $this->assertCount(1, $exampleChunks);
    }

    public function test_null_question_variations_and_customer_response_example_produce_no_chunk_for_those_fields(): void
    {
        $version = $this->publishedVersion([
            'approved_content' => 'Short.',
            'question_variations' => null,
            'customer_response_example' => null,
        ]);

        app(KnowledgeChunkingService::class)->rebuildIfServing($version);

        $this->assertCount(1, $version->chunks()->get());
    }

    public function test_chunks_inherit_is_official_fact_from_the_version(): void
    {
        $version = $this->publishedVersion([
            'approved_content' => 'A product fact.',
            'is_official_fact' => true,
            'question_variations' => null,
            'customer_response_example' => null,
        ]);

        app(KnowledgeChunkingService::class)->rebuildIfServing($version);

        $this->assertTrue($version->chunks()->first()->is_official_fact);
    }

    public function test_re_chunking_the_same_version_does_not_duplicate_rows(): void
    {
        $version = $this->publishedVersion([
            'approved_content' => 'Short.',
            'question_variations' => null,
            'customer_response_example' => null,
        ]);
        $service = app(KnowledgeChunkingService::class);

        $service->rebuildIfServing($version);
        $service->rebuildIfServing($version);

        $this->assertCount(1, $version->chunks()->get());
    }
}
