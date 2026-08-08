<?php

namespace App\Console\Commands;

use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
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
                ? $this->fwdTakafulKnowledgeItems()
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

    /**
     * Real, publicly available FWD Takaful Malaysia product/claims
     * information (researched 2026-08, see docs/progress.md Slice 7 section
     * for sources) — used so this org's retrieval query exercises genuinely
     * varied real-world text instead of synthetic filler.
     */
    private function fwdTakafulKnowledgeItems(): array
    {
        $items = [
            ['FWD Medical Care+ overview', 'FWD Medical Care+ is an online Shariah-compliant takaful medical card that covers hospitalisation, surgical expenses, and other medical-related costs. Customers can save up to 45% on contributions by choosing a deductible option.', "What does FWD Medical Care+ cover?\nTell me about the FWD medical card.", 'FWD Medical Care+ is our online medical takaful card — it covers hospitalisation, surgery, and related medical costs, and you can lower your monthly contribution by up to 45% if you choose the deductible option.'],
            ['FWD Medical Care+ panel hospital admission', 'Policyholders can enjoy hassle-free hospital admission at panel hospitals with no need to pay upfront and claim later. FWD Takaful has a wide network of panel hospitals across Malaysia.', "Do I need to pay first at the hospital?\nHow does cashless admission work?", "No — at any of our panel hospitals, you don't pay upfront. Just show your medical card and FWD settles directly with the hospital."],
            ['FWD Medical Care+ no lifetime limit', 'There is no lifetime limit on comprehensive medical coverage for inpatient and outpatient treatments under FWD Medical Care+.', "Is there a lifetime limit on the medical card?\nWhat's the maximum I can claim over my lifetime?", "There's no lifetime limit on your comprehensive coverage — inpatient and outpatient treatments are covered without a lifetime cap."],
            ['FWD Medical Care+ pre and post hospitalisation', 'FWD Medical Care+ covers pre- and post-hospitalisation expenses for a specific period around the admission, in addition to the hospital stay itself.', 'Are doctor visits before and after my hospital stay covered?', 'Yes, pre- and post-hospitalisation expenses within the covered period are included, not just the admission itself.'],
            ['FWD Medical Care+ outpatient critical illness', 'FWD Medical Care+ includes outpatient benefits for critical illnesses such as cancer and kidney dialysis treatment.', 'Does the medical card cover chemotherapy or dialysis as an outpatient?', 'Yes — outpatient treatment for critical illnesses like cancer (chemotherapy) and kidney dialysis is covered.'],
            ['FWD Medical Care+ emergency treatment coverage', 'Emergency medical treatment is covered within Malaysia and at selected international locations under FWD Medical Care+.', "What if I need emergency treatment while overseas?\nIs emergency care covered outside Malaysia?", 'Emergency treatment is covered both within Malaysia and at selected international locations, so overseas emergencies are protected too.'],
            ['FWD Protect Direct overview', 'FWD Protect Direct is an online term family takaful plan providing a death benefit of up to RM500,000, covering up to 4 family members under one plan, from RM11.17 per month.', "What is Protect Direct?\nTell me about the family term takaful plan.", 'Protect Direct is our online term family takaful plan — up to RM500,000 death benefit, covers up to 4 family members, starting from RM11.17 a month.'],
            ['FWD Protect Direct pricing', 'FWD Protect Direct starts from RM11.17 per month and is a pure protection regular-contribution family takaful term plan.', 'How much does Protect Direct cost?', 'Protect Direct starts from as low as RM11.17 a month, and it is a pure protection plan with no investment component.'],
            ['FWD claims process — three steps', 'FWD Takaful uses a three-step claim process: collect the required supporting documents, fill out the claim form, and submit the documents by mail, email, or fax.', "How do I make a claim?\nWhat's the claims process?", 'Filing a claim is a 3-step process: gather your supporting documents, complete the claim form, then send everything in by mail, email, or fax.'],
            ['FWD claims processing time', 'Claims take up to 7 working days to process from the date FWD receives the complete set of documents.', 'How long does a claim take to process?', 'Once we receive your complete documents, processing takes up to 7 working days.'],
            ['FWD claims exclusions', 'FWD Takaful policies have three exclusions: suicide or self-inflicted acts, unlawful acts, and war.', "What's not covered by my takaful plan?\nAre there any claim exclusions?", 'There are just three exclusions across our plans: suicide or self-inflicted acts, unlawful acts, and war.'],
            ['FWD claims contact channels', "For claims support, customers can reach FWD Takaful by email at contact.my@fwd.com, the Malaysia hotline 1300 13 7988, or internationally at +603 2771 7771 (Mon-Fri, 9am-6pm). FWD's chatbot Fi is available 24/7.", 'How do I contact FWD about my claim?', 'You can reach us by email at contact.my@fwd.com, call 1300 13 7988 (Mon-Fri 9am-6pm), or chat with our bot Fi anytime, 24/7.'],
            ['FWD Critical Illness Rider', 'FWD Critical Illness Rider pays 100% of the sum covered if the person covered is first diagnosed with a critical illness (or first undergoes the relevant medical procedure) while the rider is in force.', 'What does the Critical Illness Rider pay out?', 'On first diagnosis of a covered critical illness, the rider pays out 100% of the sum covered as a lump sum.'],
            ['FWD i-Critical Illness Rider', 'FWD i-Critical Illness Rider covers over 36 health conditions and illnesses.', 'How many conditions does the i-Critical Illness Rider cover?', 'The i-Critical Illness Rider covers over 36 different health conditions and illnesses.'],
            ['FWD Critical Illness Lite Rider', 'FWD Critical Illness Lite Rider also covers over 36 health conditions and illnesses, and can be added on top of the FWD Future First and FWD Invest First plans.', 'Can I add a critical illness rider to my investment-linked plan?', 'Yes — the Critical Illness Lite Rider covers 36+ conditions and can be attached to your Future First or Invest First plan.'],
            ['FWD Critical Illness Waiver of Contribution Rider', 'FWD Critical Illness Waiver of Contribution Rider takes care of all future contributions once the person covered is diagnosed with a critical illness.', 'What happens to my premiums if I get diagnosed with a critical illness?', 'With the CI Waiver of Contribution Rider, all your future contributions are waived once a covered critical illness is diagnosed — your plan stays active at no further cost.'],
            ['FWD CI First plan', 'FWD CI First is a standalone regular-contribution takaful plan offering protection up to age 85, paying a lump sum cash payment in the event of a critical illness.', 'Is there a standalone critical illness plan, not just a rider?', 'Yes, CI First is a standalone critical illness plan — it protects you up to age 85 and pays a lump sum on diagnosis.'],
            ['Takaful vs conventional insurance', 'Takaful is Shariah-compliant protection based on mutual assistance among participants, as opposed to conventional insurance. FWD Takaful Berhad is a registered takaful operator under the Islamic Financial Services Act 2013, regulated by Bank Negara Malaysia.', "What's the difference between takaful and insurance?\nIs FWD Takaful Shariah-compliant?", "Takaful is based on mutual assistance and is Shariah-compliant, unlike conventional insurance. We're a registered takaful operator under the Islamic Financial Services Act 2013 and regulated by Bank Negara Malaysia."],
            ['FWD Takaful regulatory status', 'FWD Takaful Berhad is regulated by Bank Negara Malaysia under the Islamic Financial Services Act 2013.', 'Who regulates FWD Takaful?', "We're regulated by Bank Negara Malaysia under the Islamic Financial Services Act 2013."],
            ['FWD medical card reimbursement vs cashless', 'At panel hospitals, FWD Medical Care+ is cashless — the hospital bills FWD directly. At non-panel hospitals, the customer pays first and submits a reimbursement claim afterward.', 'What if the hospital is not in the FWD panel?', "At a non-panel hospital you'll need to pay first, then submit the bill to us for reimbursement — panel hospitals are cashless."],
            ['FWD Medical Care+ international coverage', 'Emergency medical treatment under FWD Medical Care+ extends to selected international locations, not just hospitals within Malaysia.', 'Is my medical card valid outside Malaysia?', 'For emergencies, yes — coverage extends to selected international locations in addition to Malaysia.'],
        ];

        return array_map(fn ($i) => [
            'title' => $i[0],
            'approved_content' => $i[1],
            'question_variations' => $i[2],
            'customer_response_example' => $i[3],
        ], $items);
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
