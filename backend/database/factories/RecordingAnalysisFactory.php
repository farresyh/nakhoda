<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\RecordingAnalysis;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecordingAnalysis>
 */
class RecordingAnalysisFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'agent_id' => User::factory(),
            'label' => fake()->sentence(3),
            'object_key' => 'recording-analyses/'.fake()->uuid().'.m4a',
            'duration_seconds' => fake()->numberBetween(300, 5400),
            'status' => 'uploaded',
            'transcript' => null,
            'analysis_summary' => null,
            'analysis_moments' => null,
            'error_message' => null,
        ];
    }
}
