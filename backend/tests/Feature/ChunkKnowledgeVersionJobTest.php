<?php

namespace Tests\Feature;

use App\Jobs\ChunkKnowledgeVersion;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\User;
use App\Services\KnowledgeChunkingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ADR-023 #5 — "a chunk only exists while its version is published+current"
 * is an invariant of the read path, but chunk creation is a queued job and
 * chunk deletion is a controller action. Between a publish that dispatches
 * the job and an unpublish/archive/re-publish that deletes the chunks, the
 * job can still run and recreate them for content the assistant may no longer
 * serve. These tests pin the job to re-check the item before writing.
 */
class ChunkKnowledgeVersionJobTest extends TestCase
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

    private function publishedItem(Organization $organization): array
    {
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
            'approved_content' => 'Claims are settled within 14 working days.',
            'question_variations' => null,
            'customer_response_example' => null,
        ]);

        $item->update(['current_version_id' => $version->id]);

        return [$item->fresh(), $version->fresh()];
    }

    private function runJob(KnowledgeVersion $version): void
    {
        (new ChunkKnowledgeVersion($version))->handle(app(KnowledgeChunkingService::class));
    }

    public function test_it_chunks_a_published_current_version(): void
    {
        [$item, $version] = $this->publishedItem(Organization::factory()->create());

        $this->runJob($version);

        $this->assertSame(1, $version->chunks()->count());
    }

    public function test_it_skips_chunking_when_the_item_stopped_being_published_before_the_job_ran(): void
    {
        [$item, $version] = $this->publishedItem(Organization::factory()->create());

        // The publish→unpublish race: the controller deleted the (not yet
        // created) chunks and moved the status back; the job is still queued.
        $item->update(['status' => 'draft']);

        $this->runJob($version);

        $this->assertSame(0, $version->chunks()->count());
        Http::assertNothingSent();
    }

    public function test_it_skips_chunking_when_the_version_is_no_longer_current(): void
    {
        [$item, $version] = $this->publishedItem(Organization::factory()->create());
        $leader = User::factory()->create([
            'organization_id' => $item->organization_id,
            'role' => 'leader',
            'status' => 'active',
        ]);

        // A second publish moved current_version_id on before this job ran.
        $newerVersion = KnowledgeVersion::factory()->create([
            'organization_id' => $item->organization_id,
            'knowledge_item_id' => $item->id,
            'created_by' => $leader->id,
            'version_number' => 2,
            'approved_content' => 'A newer answer.',
            'question_variations' => null,
            'customer_response_example' => null,
        ]);
        $item->update(['current_version_id' => $newerVersion->id]);

        $this->runJob($version);

        $this->assertSame(0, $version->chunks()->count());
    }

    public function test_it_skips_chunking_when_the_item_was_soft_deleted(): void
    {
        [$item, $version] = $this->publishedItem(Organization::factory()->create());

        $item->delete();

        $this->runJob($version);

        $this->assertSame(0, $version->chunks()->count());
    }

    public function test_it_skips_chunking_when_the_item_was_archived(): void
    {
        [$item, $version] = $this->publishedItem(Organization::factory()->create());

        $item->update(['status' => 'archived']);

        $this->runJob($version);

        $this->assertSame(0, $version->chunks()->count());
    }
}
