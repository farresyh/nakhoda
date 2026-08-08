<?php

namespace App\Console\Commands;

use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Support\FwdTakafulKnowledgeContent;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9 Slice 7 (docs/adr.md ADR-037, ADR-031's "tiada query >1s pada
 * skala seed" pass criterion) — a one-off, dev-only data generator to run
 * EXPLAIN ANALYZE against realistic row counts (10 orgs, ~200 agents,
 * hundreds of knowledge_items/chunks, thousands of messages). NOT part of
 * `--seed` / DatabaseSeeder — run explicitly (`php artisan performance:seed`)
 * against a freshly migrated dev DB, never against data anyone wants kept.
 *
 * One organization gets real FWD Takaful content (public product/claims
 * information, researched for this — not synthetic filler) so the pgvector
 * retrieval query is tested against genuinely varied text, not lorem ipsum.
 * Embeddings are still random vectors (same approach KnowledgeChunkFactory
 * already uses in tests) — real per-item OpenAI calls at this volume would
 * be slow/costly for no query-plan benefit; ANN index behaviour doesn't
 * care whether a vector is semantically real, only that it's a real
 * 1536-dim float array.
 */
class SeedPerformanceScale extends Command
{
    protected $signature = 'performance:seed';

    protected $description = 'Wipe and reseed the dev DB at realistic scale for Phase 9 Slice 7 EXPLAIN ANALYZE checks';

    private const ORG_COUNT = 10;

    private const AGENTS_PER_ORG = 20;

    private const SYNTHETIC_ITEMS_PER_ORG = 35;

    private const CONVERSATIONS_PER_AGENT = 20;

    public function handle(): void
    {
        $this->warn('This wipes ALL data in the current database connection and reseeds at performance scale.');

        $this->truncateAll();

        $this->info('Creating organizations + sharing groups...');
        $organizations = $this->createOrganizations();

        $this->info('Creating users (~'.(self::ORG_COUNT * (self::AGENTS_PER_ORG + 1)).')...');
        $usersByOrg = $this->createUsers($organizations);

        $this->info('Creating products + categories...');
        [$productsByOrg, $categoriesByOrg] = $this->createProductsAndCategories($organizations);

        $this->info('Creating knowledge items + versions + chunks (this is the slow part)...');
        $this->createKnowledgeContent($organizations, $usersByOrg, $productsByOrg, $categoriesByOrg);

        $this->info('Creating conversations + messages (bulk insert)...');
        $this->createConversationsAndMessages($organizations, $usersByOrg);

        $this->info('Done. Row counts:');
        foreach (['organizations', 'users', 'products', 'knowledge_categories', 'knowledge_items', 'knowledge_versions', 'knowledge_chunks', 'conversations', 'messages'] as $table) {
            $this->line("  {$table}: ".DB::table($table)->count());
        }
    }

    private function truncateAll(): void
    {
        DB::statement('TRUNCATE TABLE messages, conversations, knowledge_items, knowledge_versions, products, knowledge_categories, users, organizations, knowledge_sharing_groups RESTART IDENTITY CASCADE');
    }

    /**
     * @return Organization[]
     */
    private function createOrganizations(): array
    {
        $groupA = KnowledgeSharingGroup::create(['name' => 'Perf Group A']);
        $groupB = KnowledgeSharingGroup::create(['name' => 'Perf Group B']);

        // Org 0 is the real-content flagship, deliberately placed inside a
        // sharing group (not standalone) so the retrieval query's
        // visibleOrganizationIds actually spans multiple orgs, same as the
        // real ADR-030 client shape.
        $groupIds = [$groupA->id, $groupA->id, $groupA->id, $groupB->id, $groupB->id, $groupB->id, null, null, null, null];

        $organizations = [];
        for ($i = 0; $i < self::ORG_COUNT; $i++) {
            $organizations[] = Organization::create([
                'name' => "Perf Test Agency {$i}",
                'code' => "perf-test-{$i}",
                'vertical' => 'insurance',
                'display_name' => "Perf Test Agency {$i}",
                'status' => 'active',
                'knowledge_sharing_group_id' => $groupIds[$i],
                'tier' => 'custom',
                'agent_limit' => 99999,
                'monthly_message_quota' => 99999,
                'monthly_roleplay_quota' => 99999,
            ]);
        }

        return $organizations;
    }

    /**
     * @param  Organization[]  $organizations
     * @return array<int, array{leader: User, agents: User[]}>
     */
    private function createUsers(array $organizations): array
    {
        $usersByOrg = [];

        foreach ($organizations as $org) {
            $leader = User::create([
                'organization_id' => $org->id,
                'name' => "Leader {$org->id}",
                'email' => "perf.leader.{$org->id}@nakhoda.test",
                'password' => 'password',
                'role' => 'leader',
                'status' => 'active',
            ]);

            $agents = [];
            for ($a = 0; $a < self::AGENTS_PER_ORG; $a++) {
                $agents[] = User::create([
                    'organization_id' => $org->id,
                    'name' => "Agent {$org->id}-{$a}",
                    'email' => "perf.agent.{$org->id}.{$a}@nakhoda.test",
                    'password' => 'password',
                    'role' => 'agent',
                    'status' => 'active',
                ]);
            }

            $usersByOrg[$org->id] = ['leader' => $leader, 'agents' => $agents];
        }

        return $usersByOrg;
    }

    private function createProductsAndCategories(array $organizations): array
    {
        $productsByOrg = [];
        $categoriesByOrg = [];

        $productNames = ['Medical Card', 'Term Takaful', 'Critical Illness Plan', 'Family Takaful'];
        $categoryNames = ['Claims', 'Product Terms', 'Riders', 'General'];

        foreach ($organizations as $org) {
            $productsByOrg[$org->id] = collect($productNames)->map(fn ($name) => Product::create([
                'organization_id' => $org->id,
                'name' => $name,
                'status' => 'active',
            ]))->all();

            $categoriesByOrg[$org->id] = collect($categoryNames)->map(fn ($name) => KnowledgeCategory::create([
                'organization_id' => $org->id,
                'name' => $name,
                'status' => 'active',
            ]))->all();
        }

        return [$productsByOrg, $categoriesByOrg];
    }

    private function createKnowledgeContent(array $organizations, array $usersByOrg, array $productsByOrg, array $categoriesByOrg): void
    {
        $flagship = $organizations[0];
        $bar = $this->output->createProgressBar(count($organizations));

        foreach ($organizations as $org) {
            $leader = $usersByOrg[$org->id]['leader'];
            $products = $productsByOrg[$org->id];
            $categories = $categoriesByOrg[$org->id];

            $items = $org->id === $flagship->id
                ? FwdTakafulKnowledgeContent::items()
                : $this->syntheticKnowledgeItems(self::SYNTHETIC_ITEMS_PER_ORG, $org->id);

            $chunkRows = [];
            $nextChunkId = (DB::table('knowledge_chunks')->max('id') ?? 0) + 1;

            foreach ($items as $item) {
                $knowledgeItem = KnowledgeItem::create([
                    'organization_id' => $org->id,
                    'title' => $item['title'],
                    'category_id' => $categories[array_rand($categories)]->id,
                    'product_id' => $products[array_rand($products)]->id,
                    'status' => 'published',
                    'created_by' => $leader->id,
                ]);

                $version = KnowledgeVersion::create([
                    'knowledge_item_id' => $knowledgeItem->id,
                    'organization_id' => $org->id,
                    'version_number' => 1,
                    'approved_content' => $item['approved_content'],
                    'language' => 'en',
                    'question_variations' => $item['question_variations'],
                    'customer_response_example' => $item['customer_response_example'],
                    'is_official_fact' => true,
                    'creation_method' => 'manual',
                    'created_by' => $leader->id,
                    'approved_by' => $leader->id,
                    'approved_at' => now(),
                ]);

                $knowledgeItem->update(['current_version_id' => $version->id]);

                foreach ([
                    ['approved_content', $item['approved_content']],
                    ['question_variations', $item['question_variations']],
                    ['customer_response_example', $item['customer_response_example']],
                ] as [$field, $content]) {
                    $chunkRows[] = [
                        'id' => $nextChunkId++,
                        'organization_id' => $org->id,
                        'knowledge_version_id' => $version->id,
                        'is_official_fact' => true,
                        'chunk_source_field' => $field,
                        'chunk_index' => 0,
                        'content' => $content,
                        'embedding' => $this->randomVectorLiteral(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            foreach (array_chunk($chunkRows, 200) as $batch) {
                DB::table('knowledge_chunks')->insert($batch);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
    }

    private function createConversationsAndMessages(array $organizations, array $usersByOrg): void
    {
        $nextConversationId = 1;
        $nextMessageId = 1;
        $conversationRows = [];
        $messageRows = [];

        // Spread creation timestamps across the current + prior month so
        // UsageService's `created_at >= start of month` filter actually
        // excludes a realistic chunk of rows, not just count everything.
        $now = Carbon::now();

        foreach ($organizations as $org) {
            foreach ($usersByOrg[$org->id]['agents'] as $agent) {
                for ($c = 0; $c < self::CONVERSATIONS_PER_AGENT; $c++) {
                    $createdAt = (clone $now)->subDays(random_int(0, 55))->subMinutes(random_int(0, 1440));
                    $conversationId = $nextConversationId++;

                    $conversationRows[] = [
                        'id' => $conversationId,
                        'organization_id' => $org->id,
                        'agent_id' => $agent->id,
                        'title' => 'Perf test conversation '.$conversationId,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ];

                    $messageRows[] = [
                        'id' => $nextMessageId++,
                        'organization_id' => $org->id,
                        'conversation_id' => $conversationId,
                        'role' => 'agent',
                        'content' => 'What does the medical card cover for outpatient treatment?',
                        'response_status' => null,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ];
                    $messageRows[] = [
                        'id' => $nextMessageId++,
                        'organization_id' => $org->id,
                        'conversation_id' => $conversationId,
                        'role' => 'assistant',
                        'content' => 'Based on the approved knowledge base, here is the answer...',
                        'response_status' => 'answered',
                        'created_at' => $createdAt->copy()->addSeconds(5),
                        'updated_at' => $createdAt->copy()->addSeconds(5),
                    ];
                }
            }
        }

        foreach (array_chunk($conversationRows, 500) as $batch) {
            DB::table('conversations')->insert($batch);
        }
        foreach (array_chunk($messageRows, 1000) as $batch) {
            DB::table('messages')->insert($batch);
        }
    }

    private function randomVectorLiteral(): string
    {
        $values = [];
        for ($i = 0; $i < 1536; $i++) {
            $values[] = mt_rand(-1000, 1000) / 1000;
        }

        return '['.implode(',', $values).']';
    }

    private function syntheticKnowledgeItems(int $count, int $orgId): array
    {
        $productTypes = ['Term Life Takaful', 'Medical Card', 'Critical Illness Plan', 'Family Takaful', 'Investment-Linked Takaful'];
        $topics = ['claim process', 'coverage details', 'monthly contribution', 'exclusions', 'renewal terms', 'rider options', 'waiting period', 'panel hospital list'];

        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $product = $productTypes[$i % count($productTypes)];
            $topic = $topics[$i % count($topics)];
            $items[] = [
                'title' => "{$product} — {$topic} (org {$orgId} item {$i})",
                'approved_content' => "This is the approved grounding content describing {$topic} for the {$product} plan offered by this agency. It explains the standard terms an agent should relay to a customer asking about {$topic}.",
                'question_variations' => "What is the {$topic} for {$product}?\nCan you explain {$topic} on {$product}?",
                'customer_response_example' => "For {$product}, here's how {$topic} works: this plan follows our standard terms, and I can walk you through the specifics.",
            ];
        }

        return $items;
    }
}
