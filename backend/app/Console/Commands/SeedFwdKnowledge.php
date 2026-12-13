<?php

namespace App\Console\Commands;

use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Services\KnowledgeChunkingService;
use App\Support\FwdTakafulKnowledgeContent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Founder request (2026-08-08 session, following Phase 9 Slice 7's
 * EXPLAIN ANALYZE dataset work): replace "Demo Insurance Agency"'s generic
 * placeholder knowledge (Motor Comprehensive Plus / Life Protector 360,
 * hand-authored by demo:seed) with real, permanent FWD Takaful content —
 * same 21-item corpus as `performance:seed`'s flagship org, but with real
 * OpenAI embeddings (not random vectors) since this is meant to actually be
 * queried, not just load-tested. NOT part of `--seed`/`demo:seed` — run
 * explicitly, idempotent-guarded (safe to re-run, replaces rather than
 * duplicates).
 */
class SeedFwdKnowledge extends Command
{
    protected $signature = 'fwd:seed-knowledge';

    protected $description = "Replace Demo Insurance Agency's placeholder knowledge items with real FWD Takaful content (real embeddings)";

    public function __construct(private readonly KnowledgeChunkingService $chunking)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $org = Organization::where('code', 'demo-insurance')->first();
        if (! $org) {
            $this->error('Expected the seeded "Demo Insurance Agency" org (code demo-insurance) to exist — run php artisan migrate --seed first.');

            return self::FAILURE;
        }

        $leader = User::where('organization_id', $org->id)->where('role', 'leader')->first();
        if (! $leader) {
            $this->error('No leader found for Demo Insurance Agency.');

            return self::FAILURE;
        }

        $this->info('Removing existing placeholder knowledge items for Demo Insurance Agency...');
        $existing = KnowledgeItem::where('organization_id', $org->id)->get();
        $oldVersionIds = KnowledgeVersion::whereIn('knowledge_item_id', $existing->pluck('id'))->pluck('id');
        // demo:seed's hand-authored Knowledge Assistant conversations cite
        // these versions as message_sources — that FK must go before the
        // version itself can be deleted.
        DB::table('message_sources')->whereIn('knowledge_version_id', $oldVersionIds)->delete();
        foreach ($existing as $item) {
            KnowledgeVersion::where('knowledge_item_id', $item->id)->get()->each(function (KnowledgeVersion $version) {
                $version->chunks()->delete();
                $version->delete();
            });
            $item->forceDelete();
        }
        $this->line("  removed {$existing->count()} old knowledge item(s).");

        $this->info('Removing placeholder products no longer referenced by any content...');
        Product::where('organization_id', $org->id)->delete();

        $claimsCategory = KnowledgeCategory::firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Proses Tuntutan'],
            ['status' => 'active']
        );
        $termsCategory = KnowledgeCategory::firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Terma Polisi'],
            ['status' => 'active']
        );

        $medicalCard = Product::create(['organization_id' => $org->id, 'name' => 'FWD Medical Care+', 'status' => 'active']);
        $protectDirect = Product::create(['organization_id' => $org->id, 'name' => 'FWD Protect Direct', 'status' => 'active']);
        $ciRiders = Product::create(['organization_id' => $org->id, 'name' => 'FWD Critical Illness Riders', 'status' => 'active']);
        $general = Product::create(['organization_id' => $org->id, 'name' => 'General / Takaful Basics', 'status' => 'active']);

        $this->info('Creating 21 real FWD Takaful knowledge items with real OpenAI embeddings (calls the API, takes a moment)...');
        $bar = $this->output->createProgressBar(count(FwdTakafulKnowledgeContent::items()));

        foreach (FwdTakafulKnowledgeContent::items() as $data) {
            [$product, $category] = $this->classify($data['title'], $medicalCard, $protectDirect, $ciRiders, $general, $claimsCategory, $termsCategory);

            $item = KnowledgeItem::create([
                'organization_id' => $org->id,
                'title' => $data['title'],
                'category_id' => $category->id,
                'product_id' => $product->id,
                'status' => 'published',
                'created_by' => $leader->id,
            ]);

            $version = KnowledgeVersion::create([
                'knowledge_item_id' => $item->id,
                'organization_id' => $org->id,
                'version_number' => 1,
                'approved_content' => $data['approved_content'],
                'language' => 'en',
                'question_variations' => $data['question_variations'],
                'customer_response_example' => $data['customer_response_example'],
                'is_official_fact' => true,
                'creation_method' => 'manual',
                'created_by' => $leader->id,
                'approved_by' => $leader->id,
                'approved_at' => now(),
            ]);

            $item->update(['current_version_id' => $version->id]);
            $this->chunking->rebuildIfServing($version);

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Done — Demo Insurance Agency now has 21 real, permanent FWD Takaful knowledge items with real embeddings.');

        return self::SUCCESS;
    }

    private function classify(string $title, Product $medicalCard, Product $protectDirect, Product $ciRiders, Product $general, KnowledgeCategory $claims, KnowledgeCategory $terms): array
    {
        $product = match (true) {
            str_contains($title, 'Medical Care+') => $medicalCard,
            str_contains($title, 'Protect Direct') => $protectDirect,
            str_contains($title, 'Critical Illness') || str_contains($title, 'CI ') || str_contains($title, 'CI First') => $ciRiders,
            default => $general,
        };

        $category = str_contains($title, 'claims') ? $claims : $terms;

        return [$product, $category];
    }
}
