<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'code' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 9999),
            'vertical' => 'insurance',
            'display_name' => $name,
            'status' => 'active',
        ];
    }
}
