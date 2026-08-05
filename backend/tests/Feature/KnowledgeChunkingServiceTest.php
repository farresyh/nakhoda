<?php

namespace Tests\Feature;

use App\Models\KnowledgeVersion;
use App\Models\Organization;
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

        Http::fake([
            'api.openai.com/*' => Http::response([
                'data' => [['embedding' => array_fill(0, 1536, 0.1)]],
            ]),
        ]);

        config(['services.openai.key' => 'test-key']);
    }

    public function test_short_approved_content_produces_exactly_one_chunk(): void
    {
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'approved_content' => 'A short answer.',
            'question_variations' => null,
            'customer_response_example' => null,
        ]);

        app(KnowledgeChunkingService::class)->chunkAndEmbed($version);

        $chunks = $version->chunks()->get();
        $this->assertCount(1, $chunks);
        $this->assertSame('approved_content', $chunks->first()->chunk_source_field);
        $this->assertSame(0, $chunks->first()->chunk_index);
    }

    public function test_long_approved_content_is_split_with_overlap(): void
    {
        // 5,000 chars, well past the 2,000-char target — expect multiple
        // chunks, each overlapping the previous by ~200 chars.
        $content = str_repeat('word ', 1000); // 5,000 chars
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'approved_content' => $content,
            'question_variations' => null,
            'customer_response_example' => null,
        ]);

        app(KnowledgeChunkingService::class)->chunkAndEmbed($version);

        $chunks = $version->chunks()->orderBy('chunk_index')->get();
        $this->assertGreaterThan(1, $chunks->count());
        $this->assertTrue($chunks->every(fn ($chunk) => $chunk->chunk_source_field === 'approved_content'));
        $this->assertSame(range(0, $chunks->count() - 1), $chunks->pluck('chunk_index')->toArray());

        // The tail of chunk 0 should reappear at the head of chunk 1 — the overlap.
        $overlapFromChunkZero = mb_substr($chunks[0]->content, -100);
        $this->assertStringContainsString($overlapFromChunkZero, $chunks[1]->content);
    }

    public function test_question_variations_and_customer_response_example_are_each_exactly_one_chunk_even_when_long(): void
    {
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'approved_content' => 'Short.',
            'question_variations' => str_repeat('How much is the premium? ', 200), // way over 2,000 chars
            'customer_response_example' => str_repeat('The premium is calculated based on... ', 200),
        ]);

        app(KnowledgeChunkingService::class)->chunkAndEmbed($version);

        $variationChunks = $version->chunks()->where('chunk_source_field', 'question_variations')->get();
        $exampleChunks = $version->chunks()->where('chunk_source_field', 'customer_response_example')->get();

        $this->assertCount(1, $variationChunks);
        $this->assertCount(1, $exampleChunks);
    }

    public function test_null_question_variations_and_customer_response_example_produce_no_chunk_for_those_fields(): void
    {
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'approved_content' => 'Short.',
            'question_variations' => null,
            'customer_response_example' => null,
        ]);

        app(KnowledgeChunkingService::class)->chunkAndEmbed($version);

        $this->assertCount(1, $version->chunks()->get());
    }

    public function test_chunks_inherit_content_type_from_the_version(): void
    {
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'approved_content' => 'A product fact.',
            'content_type' => 'product_fact',
            'question_variations' => null,
            'customer_response_example' => null,
        ]);

        app(KnowledgeChunkingService::class)->chunkAndEmbed($version);

        $this->assertSame('product_fact', $version->chunks()->first()->content_type);
    }

    public function test_re_chunking_the_same_version_does_not_duplicate_rows(): void
    {
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'approved_content' => 'Short.',
            'question_variations' => null,
            'customer_response_example' => null,
        ]);
        $service = app(KnowledgeChunkingService::class);

        $service->chunkAndEmbed($version);
        $service->chunkAndEmbed($version);

        $this->assertCount(1, $version->chunks()->get());
    }
}
