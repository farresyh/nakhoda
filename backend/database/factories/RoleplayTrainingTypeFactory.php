<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\RoleplayTrainingType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoleplayTrainingType>
 */
class RoleplayTrainingTypeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->unique()->words(2, true),
            'status' => 'active',
        ];
    }
}
