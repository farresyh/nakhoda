<?php

namespace Database\Factories;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeVersion>
 */
class KnowledgeVersionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'knowledge_item_id' => KnowledgeItem::factory(),
            'version_number' => 1,
            'approved_content' => fake()->paragraphs(3, true),
            'language' => 'mixed',
            'tags' => [],
            'question_variations' => null,
            'customer_response_example' => null,
            'content_type' => 'general',
            'creation_method' => 'manual',
            'effective_date' => null,
            'created_by' => User::factory(),
            'approved_by' => null,
            'approved_at' => null,
        ];
    }
}
