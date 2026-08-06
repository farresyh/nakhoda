<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\RoleplayScenario;
use App\Models\RoleplayTrainingType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoleplayScenario>
 */
class RoleplayScenarioFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'created_by' => null,
            // A closure, not a bare factory — RoleplayTrainingType is
            // org-scoped, so it must be created under the SAME organization
            // this scenario ends up with (including one overridden by the
            // caller), not a fresh, mismatched one of its own. A plain
            // `RoleplayTrainingType::factory()` default would silently
            // create it under an unrelated organization whenever a test
            // overrides organization_id without also overriding this.
            'training_type_id' => fn (array $attributes) => RoleplayTrainingType::factory()
                ->create(['organization_id' => $attributes['organization_id']])->id,
            'product_id' => null,
            'title' => fake()->unique()->sentence(3),
            'customer_personality' => 'skeptical',
            'difficulty' => 'medium',
            'language' => 'en',
            'situation_brief' => fake()->paragraph(),
            'status' => 'active',
        ];
    }
}
