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
 * ADR-096 — chunk granularity is 600/80 with bounds derived from the constants,
 * and the rebuild path is the only writer that gates on servability.
 */
class KnowledgeChunkingPolicyTest extends TestCase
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

    private function versionWith(string $content): KnowledgeVersion
    {
        return KnowledgeVersion::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'approved_content' => $content,
            'question_variations' => null,
            'customer_response_example' => null,
        ]);
    }

    private function publishedVersionWith(string $content): KnowledgeVersion
    {
        $organization = Organization::factory()->create();
        $leader = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'status' => 'published',
            'created_by' => $leader->id,
        ]);
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'created_by' => $leader->id,
            'approved_content' => $content,
            'question_variations' => null,
            'customer_response_example' => null,
        ]);
        $item->update(['current_version_id' => $version->id]);

        return $version->fresh();
    }

    public function test_the_policy_is_600_characters_with_80_overlap(): void
    {
        $this->assertSame(600, KnowledgeChunkingService::CHUNK_TARGET_CHARS);
        $this->assertSame(80, KnowledgeChunkingService::CHUNK_OVERLAP_CHARS);
    }

    public function test_every_chunk_respects_the_target_and_the_overlap(): void
    {
        $version = $this->publishedVersionWith(str_repeat('word ', 600)); // 3,000 chars
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($version));

        $chunks = $version->chunks()->orderBy('chunk_index')->get()->values();
        $this->assertGreaterThan(1, $chunks->count());

        foreach ($chunks as $i => $chunk) {
            $length = mb_strlen($chunk->content);
            $this->assertLessThanOrEqual(KnowledgeChunkingService::CHUNK_TARGET_CHARS, $length);
            if ($i < $chunks->count() - 1) {
                $this->assertSame(KnowledgeChunkingService::CHUNK_TARGET_CHARS, $length);
                $probe = mb_substr($chunk->content, -KnowledgeChunkingService::CHUNK_OVERLAP_CHARS);
                $this->assertStringContainsString($probe, $chunks[$i + 1]->content);
            }
        }
    }

    public function test_a_short_tail_is_replaced_by_a_full_window_ending_at_the_text(): void
    {
        // 1,745 chars: naive windows would end in a 185-character stub. The last
        // chunk must instead be a full target-sized window ending at the end.
        $content = str_pad('', 1745, 'x');
        $version = $this->publishedVersionWith($content);
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($version));

        $chunks = $version->chunks()->orderBy('chunk_index')->get()->values();
        $last = $chunks->last();

        $this->assertSame(KnowledgeChunkingService::CHUNK_TARGET_CHARS, mb_strlen($last->content));
        $this->assertStringEndsWith(mb_substr($content, -600), $last->content);
    }

    public function test_an_unrepresentable_policy_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        KnowledgeChunkingService::assertPolicyIsRepresentable(600, 600);
    }

    public function test_the_rebuild_path_skips_a_version_that_is_no_longer_serving(): void
    {
        $version = $this->versionWith('Claims are settled within 14 working days.');

        $rebuilt = app(KnowledgeChunkingService::class)->rebuildIfServing($version);

        $this->assertFalse($rebuilt);
        $this->assertSame(0, $version->chunks()->count());
    }

    public function test_the_rebuild_path_replaces_chunks_for_a_serving_version(): void
    {
        $version = $this->publishedVersionWith(str_repeat('y', 1300));

        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($version));
        $this->assertGreaterThan(1, $version->chunks()->count());

        $before = $version->chunks()->count();
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($version));
        $this->assertSame($before, $version->chunks()->count());
    }
}
