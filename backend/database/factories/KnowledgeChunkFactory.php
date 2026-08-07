<?php

namespace Database\Factories;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeChunk>
 */
class KnowledgeChunkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'knowledge_version_id' => KnowledgeVersion::factory(),
            'is_official_fact' => false,
            'chunk_source_field' => 'approved_content',
            'chunk_index' => 0,
            'content' => fake()->paragraph(),
            // 1536 dims to match text-embedding-3-small (migration's
            // vector(1536)) — mt_rand, not fake()->randomFloat(), because
            // calling the latter 1536 times per row noticeably slows the
            // suite down across many factory calls.
            'embedding' => array_map(fn () => mt_rand(-1000, 1000) / 1000, range(1, 1536)),
        ];
    }
}
