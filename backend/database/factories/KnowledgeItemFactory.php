<?php

namespace Database\Factories;

use App\Models\KnowledgeItem;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeItem>
 */
class KnowledgeItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'title' => fake()->unique()->sentence(4),
            'category_id' => null,
            'product_id' => null,
            'status' => 'draft',
            'current_version_id' => null,
            'created_by' => User::factory(),
        ];
    }
}
