<?php

namespace Database\Factories;

use App\Models\LlmProviderBalance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LlmProviderBalance>
 */
class LlmProviderBalanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'provider' => 'deepinfra',
            'amount' => fake()->randomFloat(4, 0, 100),
            'note' => null,
            'recorded_by' => null,
        ];
    }
}
