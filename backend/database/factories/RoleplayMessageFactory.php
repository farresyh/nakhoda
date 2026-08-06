<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\RoleplayMessage;
use App\Models\RoleplaySession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoleplayMessage>
 */
class RoleplayMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'roleplay_session_id' => RoleplaySession::factory(),
            'role' => 'agent',
            'content' => fake()->sentence(),
        ];
    }
}
