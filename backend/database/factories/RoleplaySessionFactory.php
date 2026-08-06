<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoleplaySession>
 */
class RoleplaySessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            // Closures, not bare factories — both User and RoleplayScenario
            // are org-scoped, so each must be created under the SAME
            // organization this session ends up with (including one
            // overridden by the caller), same reasoning as
            // RoleplayScenarioFactory's training_type_id fix.
            'agent_id' => fn (array $attributes) => User::factory()
                ->create(['organization_id' => $attributes['organization_id'], 'role' => 'agent', 'status' => 'active'])->id,
            'roleplay_scenario_id' => fn (array $attributes) => RoleplayScenario::factory()
                ->create(['organization_id' => $attributes['organization_id']])->id,
            'scenario_title' => fake()->sentence(3),
            'training_type_name' => 'Objection Handling',
            'product_id' => null,
            'customer_personality' => 'skeptical',
            'difficulty' => 'medium',
            'language' => 'en',
            'situation_brief' => fake()->paragraph(),
            'status' => 'active',
            'coaching_strengths' => null,
            'coaching_improvement_areas' => null,
            'coaching_missed_concerns' => null,
            'coaching_better_response_example' => null,
            'coaching_recommended_next_step' => null,
            'coaching_score' => null,
            'ended_at' => null,
        ];
    }
}
