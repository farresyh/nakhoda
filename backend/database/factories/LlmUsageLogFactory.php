<?php

namespace Database\Factories;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LlmUsageLog>
 */
class LlmUsageLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'agent_id' => null,
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'purpose' => 'chat',
            'prompt_tokens' => fake()->numberBetween(50, 500),
            'cached_tokens' => 0,
            'completion_tokens' => fake()->numberBetween(20, 300),
            'audio_seconds' => null,
        ];
    }
}
