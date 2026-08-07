<?php

namespace Database\Factories;

use App\Models\KnowledgeSharingGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeSharingGroup>
 */
class KnowledgeSharingGroupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Group',
        ];
    }
}
