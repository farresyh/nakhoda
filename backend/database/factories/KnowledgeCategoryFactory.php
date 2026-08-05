<?php

namespace Database\Factories;

use App\Models\KnowledgeCategory;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeCategory>
 */
class KnowledgeCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->unique()->words(2, true),
            'description' => null,
            'sort_order' => 0,
            'status' => 'active',
        ];
    }
}
