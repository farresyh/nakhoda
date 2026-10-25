<?php

namespace Tests\Feature;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ADR-096 decision 6 — the rebuild command selects and reports; it never owns the
 * policy and never writes unless --apply is passed.
 */
class RechunkKnowledgeCommandTest extends TestCase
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

    private function servingVersion(int $length = 1300): KnowledgeVersion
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
            'approved_content' => str_repeat('z', $length),
            'question_variations' => null,
            'customer_response_example' => null,
        ]);
        $item->update(['current_version_id' => $version->id]);

        return $version->fresh();
    }

    public function test_it_is_a_dry_run_by_default_and_writes_nothing(): void
    {
        $version = $this->servingVersion();

        Artisan::call('knowledge:rechunk');
        $output = Artisan::output();

        $this->assertStringContainsString('mode=dry-run', $output);
        $this->assertStringContainsString("version={$version->id} expected=", $output);
        $this->assertSame(0, $version->chunks()->count());
        $this->assertStringContainsString('nothing was written', $output);
    }

    public function test_apply_rebuilds_the_serving_version_to_the_planned_count(): void
    {
        $version = $this->servingVersion(1300);

        Artisan::call('knowledge:rechunk', ['--apply' => true]);
        $output = Artisan::output();

        $this->assertStringContainsString('mode=apply', $output);
        $this->assertStringContainsString('applied=', $output);
        // 1,300 chars at 600/80 -> 3 windows, the last one replaced by a full
        // window ending at the text, so exactly 3 approved_content chunks.
        $this->assertSame(3, $version->chunks()->count());
    }

    public function test_the_knowledge_version_option_scopes_the_run(): void
    {
        $first = $this->servingVersion(700);
        $second = $this->servingVersion(700);

        Artisan::call('knowledge:rechunk', ['--apply' => true, '--knowledge-version' => $second->id]);

        $this->assertSame(0, $first->chunks()->count());
        $this->assertGreaterThan(0, $second->chunks()->count());
    }

    public function test_a_version_that_stopped_serving_is_skipped(): void
    {
        $version = $this->servingVersion(700);
        // Unpublish between selection and rebuild: the in-transaction check must
        // refuse rather than recreate chunks for content that no longer serves.
        KnowledgeItem::query()->whereKey($version->knowledge_item_id)->update(['status' => 'draft']);

        Artisan::call('knowledge:rechunk', ['--apply' => true]);
        $output = Artisan::output();

        $this->assertStringContainsString('No serving knowledge versions matched', $output);
        $this->assertSame(0, $version->chunks()->count());
    }
}
