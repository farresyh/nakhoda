<?php

namespace Tests\Feature;

use App\Jobs\ChunkKnowledgeVersion;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Services\KnowledgeChunkingService;
use App\Services\OpenAiEmbeddingService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** Only ordinary publishing and retrieval with disposable knowledge and fake embeddings. */
final class KnowledgeAnswerLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const QUESTION = 'How long does the fixture claim take?';

    private Organization $organization;

    private User $leader;

    private User $agent;

    public function createApplication()
    {
        $pg = getenv('DB_CONNECTION') === 'pgsql';
        if ($pg) {
            require_once __DIR__.'/../Support/chat-guard.php';
            chatAssertEnvironment(getenv());
            chatAssertDisposableCheckout(dirname(__DIR__, 2));
        }
        $app = parent::createApplication();
        if ($app['config']->get('database.default') === 'pgsql') {
            if (! $pg) {
                throw new RuntimeException('Explicit disposable PostgreSQL settings are required.');
            }
            chatAssertRuntimeDatabase($app['db']->connection()->getPdo());
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['embedding' => array_fill(0, 1536, 0.1)]]])]);
        config(['services.openai.key' => 'synthetic-only']);
        Bus::fake([ChunkKnowledgeVersion::class]);
        $this->organization = Organization::factory()->create();
        $this->leader = User::factory()->create(['organization_id' => $this->organization->id, 'role' => 'leader', 'status' => 'active']);
        $this->agent = User::factory()->create(['organization_id' => $this->organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function publish(string $content, ?string $example = null, array $extra = []): KnowledgeItem
    {
        $id = $this->actingAs($this->leader)->postJson('/api/leader/knowledge-items', [
            'title' => 'Fixture facts', 'approved_content' => $content,
            'question_variations' => self::QUESTION, 'customer_response_example' => $example, ...$extra,
        ])->assertCreated()->json('knowledge_item.id');
        $this->postJson("/api/leader/knowledge-items/{$id}/publish")->assertOk();

        return KnowledgeItem::findOrFail($id);
    }

    private function retrieve(array $scope = [])
    {
        return $this->actingAs($this->agent)->postJson('/api/retrieve', ['query' => self::QUESTION, ...$scope])->assertOk();
    }

    public function test_blank_example_falls_through_to_substantive_approved_content(): void
    {
        $item = $this->publish('The approved fixture says seven days.', "\u{00a0}\u{2003}");
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($item->currentVersion));
        $this->retrieve()->assertJsonPath('gatekeeper_match', false)->assertJsonCount(1, 'chunks')
            ->assertJsonPath('chunks.0.chunk_source_field', 'approved_content')
            ->assertJsonPath('chunks.0.content', 'The approved fixture says seven days.');
    }

    public function test_blank_imported_index_rows_do_not_crowd_approved_text_out_of_the_top_five(): void
    {
        $item = $this->publish('Authoritative fixture: claims take seven days.');
        $version = $item->currentVersion;
        $blank = '	 ​　';
        $last = null;

        // Older index builds could store blank rich-text segments. They match
        // this synthetic query vector more closely and are older than the fact.
        for ($i = 0; $i < 6; $i++) {
            $last = KnowledgeChunk::create([
                'organization_id' => $item->organization_id, 'knowledge_version_id' => $version->id,
                'chunk_source_field' => 'approved_content', 'chunk_index' => $i,
                'content' => $blank, 'embedding' => array_fill(0, 1536, 0.1), 'is_official_fact' => false,
            ]);
        }
        $real = KnowledgeChunk::create([
            'organization_id' => $item->organization_id, 'knowledge_version_id' => $version->id,
            'chunk_source_field' => 'approved_content', 'chunk_index' => 6,
            'content' => $version->approved_content, 'embedding' => [1.0, ...array_fill(0, 1535, 0.0)],
            'is_official_fact' => false,
        ]);

        $this->retrieve()->assertJsonPath('gatekeeper_match', false)->assertJsonCount(1, 'chunks')
            ->assertJsonPath('chunks.0.id', $real->id);
        $this->getJson("/api/knowledge-chunks/{$last->id}")->assertNotFound();
        $this->getJson("/api/knowledge-chunks/{$real->id}")->assertOk();
    }

    public function test_no_approved_index_yet_returns_no_evidence_without_an_embedding(): void
    {
        $this->publish('Awaiting the authorized index job.');
        $this->retrieve()->assertExactJson(['gatekeeper_match' => false, 'chunks' => []]);
        Http::assertNothingSent();
    }

    public function test_faq_and_vector_paths_obey_the_same_existing_product_and_category_scope(): void
    {
        $first = Product::factory()->create(['organization_id' => $this->organization->id]);
        $second = Product::factory()->create(['organization_id' => $this->organization->id]);
        $category = KnowledgeCategory::factory()->create(['organization_id' => $this->organization->id]);
        $productA = $this->publish('Product A content.', 'Only product A has this example.', ['product_id' => $first->id]);
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($productA->currentVersion));
        $item = $this->publish('Product B approved proof.', null, ['product_id' => $second->id, 'category_id' => $category->id]);
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($item->currentVersion));
        $this->retrieve(['scope' => 'product', 'product_id' => $second->id, 'category_id' => $category->id])
            ->assertJsonPath('gatekeeper_match', false)->assertJsonCount(1, 'chunks')
            ->assertJsonPath('chunks.0.content', 'Product B approved proof.');
        $this->retrieve(['scope' => 'general'])->assertExactJson(['gatekeeper_match' => false, 'chunks' => []]);
        $this->retrieve(['scope' => 'product', 'product_id' => $first->id])
            ->assertJsonPath('gatekeeper_match', false)->assertJsonCount(1, 'chunks')
            ->assertJsonPath('chunks.0.content', 'Product A content.');
    }

    public function test_product_faq_wording_uses_canonical_evidence_for_every_question(): void
    {
        $product = Product::factory()->create(['organization_id' => $this->organization->id]);
        $content = 'Plan K: 3 years of contributions can buy 15 or 20 years of coverage. Annual cash distributions start in year three.';
        $yearQuestion = 'When do distributions start for Plan K?';
        $item = $this->publish($content, 'The short script lists 15 years only.', [
            'product_id' => $product->id,
            'question_variations' => "What coverage does Plan K offer?\r\n".$yearQuestion,
        ]);
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($item->currentVersion));
        foreach (['What coverage does Plan K offer?', 'Which coverage terms can I choose for Plan K?', $yearQuestion] as $query) {
            $this->retrieve(['query' => $query])->assertJsonPath('gatekeeper_match', false)
                ->assertJsonCount(1, 'chunks')->assertJsonPath('chunks.0.content', $content);
        }
        $script = KnowledgeChunk::where('knowledge_version_id', $item->current_version_id)
            ->where('chunk_source_field', 'customer_response_example')->firstOrFail();
        $this->getJson("/api/knowledge-chunks/{$script->id}")->assertNotFound();
    }

    public function test_only_a_unique_exact_general_script_can_bypass_canonical_search(): void
    {
        $q = 'How do I respond when a prospect needs time?';
        $script = 'Acknowledge it and agree on a time to follow up.';
        $item = $this->publish('Ask without pressure.', $script, ['question_variations' => "Unrelated first line\r\n  ".$q.'  ']);
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($item->currentVersion));
        $this->retrieve(['query' => strtoupper($q)])->assertJsonPath('gatekeeper_match', true)
            ->assertJsonPath('customer_response_example', $script)->assertJsonCount(0, 'chunks');
        Http::assertSentCount(3); // Index preparation only, no request from the instant answer.
        $this->retrieve(['query' => $q.' Also give me a follow-up plan.'])
            ->assertJsonPath('gatekeeper_match', false)->assertJsonPath('chunks.0.content', 'Ask without pressure.');
        $this->retrieve(['query' => $q, 'allow_instant_faq' => false])
            ->assertJsonPath('gatekeeper_match', false)->assertJsonPath('chunks.0.content', 'Ask without pressure.');

        $this->publish('A separate published text.', null, ['question_variations' => $q]);
        $this->retrieve(['query' => $q])->assertJsonPath('gatekeeper_match', false)
            ->assertJsonPath('chunks.0.content', 'Ask without pressure.');
    }

    public function test_official_fact_without_product_never_uses_the_example_as_the_answer(): void
    {
        $item = $this->publish('Only an approved receipt is required.', 'The example mentions a signature.', ['is_official_fact' => true]);
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($item->currentVersion));
        $this->retrieve()->assertJsonPath('gatekeeper_match', false)
            ->assertJsonCount(1, 'chunks')->assertJsonPath('chunks.0.content', 'Only an approved receipt is required.');
    }

    public function test_withdrawal_and_draft_edit_preserve_the_approved_revision(): void
    {
        $item = $this->publish('Original approved proof.');
        $previous = $item->currentVersion;
        $chunker = app(KnowledgeChunkingService::class);
        $this->assertTrue($chunker->rebuildIfServing($previous));
        $this->actingAs($this->leader)->postJson("/api/leader/knowledge-items/{$item->id}/unpublish")->assertOk();
        $this->assertSame(0, $previous->chunks()->count());
        $this->putJson("/api/leader/knowledge-items/{$item->id}", ['approved_content' => 'A new reviewed fact.'])->assertOk();
        $this->assertSame('Original approved proof.', $previous->fresh()->approved_content);
        $draft = $item->fresh()->latestVersion();
        $this->assertNotSame($previous->id, $draft->id);
        $this->assertNull($draft->approved_at);
        $this->retrieve()->assertExactJson(['gatekeeper_match' => false, 'chunks' => []]);

        $this->actingAs($this->leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk()
            ->assertJsonPath('knowledge_item.current_version_id', $draft->id);
        (new ChunkKnowledgeVersion($previous))->handle($chunker);
        $this->assertSame(0, $previous->chunks()->count());
        $this->assertTrue($chunker->rebuildIfServing($draft->fresh()));
        $this->retrieve()->assertJsonPath('chunks.0.content', 'A new reviewed fact.');
    }

    public function test_later_publish_during_preparation_wins_and_an_earlier_legitimate_option_is_retired(): void
    {
        $item = $this->publish('Original indexed proof.');
        $old = $item->currentVersion;
        $normal = app(KnowledgeChunkingService::class);
        $this->assertTrue($normal->rebuildIfServing($old));
        $option = $this->retrieve()->json('chunks.0.id');
        $this->getJson("/api/knowledge-chunks/{$option}")->assertOk();

        $advanced = false;
        $building = new KnowledgeChunkingService(new class(function () use ($item, &$advanced) {
            if (! $advanced) {
                $advanced = true;
                $this->actingAs($this->leader)->putJson("/api/leader/knowledge-items/{$item->id}", [
                    'approved_content' => 'Replacement proof approved during preparation.',
                ])->assertOk();
                $this->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();
            }
        }) extends OpenAiEmbeddingService
        {

            public function __construct(private readonly Closure $advance) {}

            public function embed(string $text, ?Organization $organization = null): array
            {
                ($this->advance)();

                return array_fill(0, 1536, 0.1);
            }
        });
        $this->assertFalse($building->rebuildIfServing($old));
        $this->assertTrue($advanced);

        $this->actingAs($this->agent)->getJson("/api/knowledge-chunks/{$option}")->assertNotFound();
        $this->retrieve()->assertExactJson(['gatekeeper_match' => false, 'chunks' => []]);

        $new = $item->fresh()->currentVersion;
        $this->assertNotSame($old->id, $new->id);
        (new ChunkKnowledgeVersion($new, $old->id))->handle($normal);
        (new ChunkKnowledgeVersion($old))->handle($normal);
        (new ChunkKnowledgeVersion($new, $old->id))->handle($normal);
        $this->assertSame(0, $old->chunks()->count());
        $this->assertSame(2, $new->chunks()->count());
        $this->retrieve()->assertJsonCount(1, 'chunks')
            ->assertJsonPath('chunks.0.content', 'Replacement proof approved during preparation.');
    }

    public function test_failed_rebuild_does_not_replace_the_current_index(): void
    {
        $item = $this->publish(str_repeat('Approved policy text. ', 110));
        $version = $item->currentVersion;
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($version));
        $before = $version->chunks()->orderBy('id')->get()->map(fn ($row) => $row->getAttributes())->all();
        $this->assertGreaterThan(1, count($before));
        $broken = new KnowledgeChunkingService(new class extends OpenAiEmbeddingService
        {
            private int $started = 0;

            public function embed(string $text, ?Organization $organization = null): array
            {
                if (++$this->started > 1) {
                    throw new RuntimeException('Synthetic embedding outage.');
                }

                return array_fill(0, 1536, 0.2);
            }
        });
        try {
            $broken->rebuildIfServing($version);
            $this->fail('A partial build must not be installed.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Synthetic embedding outage.', $failure->getMessage());
        }
        $this->assertSame($before, $version->chunks()->orderBy('id')->get()->map(fn ($row) => $row->getAttributes())->all());

        $writes = 0;
        Event::listen('eloquent.created: '.KnowledgeChunk::class, function () use (&$writes) {
            if (++$writes === 2) {
                throw new RuntimeException('Synthetic replacement write failure.');
            }
        });
        try {
            app(KnowledgeChunkingService::class)->rebuildIfServing($version);
            $this->fail('A failed write transaction must leave the existing index untouched.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Synthetic replacement write failure.', $failure->getMessage());
        }
        $this->assertSame(2, $writes);
        $this->assertSame($before, $version->chunks()->orderBy('id')->get()->map(fn ($row) => $row->getAttributes())->all());
    }

    public function test_stale_materialized_inputs_never_replace_a_current_index_even_with_the_same_id(): void
    {
        $item = $this->publish('Approved current text.');
        $version = $item->currentVersion;
        $chunker = app(KnowledgeChunkingService::class);
        $this->assertTrue($chunker->rebuildIfServing($version));
        $ids = $version->chunks()->orderBy('id')->pluck('id')->all();

        $stale = clone $version;
        $stale->approved_content = 'An old in-memory snapshot.';
        $this->assertFalse($chunker->rebuildIfServing($stale));
        $this->assertSame($ids, $version->chunks()->orderBy('id')->pluck('id')->all());
        $this->retrieve()->assertJsonPath('chunks.0.content', 'Approved current text.');
    }
}
