<?php

namespace Database\Factories;

use App\Models\ClientRecord;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientRecord>
 */
class ClientRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'created_by' => User::factory(),
            'client_name' => fake()->name(),
            'date' => fake()->date(),
            'ic_number' => fake()->numerify('##########-##-####'),
            'certificate_number' => null,
            'phone_number' => fake()->numerify('01#-#######'),
            'payment_status' => fake()->randomElement(['done', 'pending']),
            'monthly_sen' => fake()->numberBetween(5000, 200000),
            'payment_collected' => fake()->randomElement([1, 2, 3]),
            'payment_method' => fake()->randomElement(['biro_angkasa', 'card', 'bank']),
            'due_date' => fake()->date(),
            'issue_date' => fake()->date(),
            'policy_status' => fake()->randomElement(['inforce', 'lapsed', 'pending']),
            'wasiat' => fake()->randomElement([true, false]),
            'birthday' => fake()->date(),
            'area' => fake()->city(),
            'school_name' => fake()->company(),
            'retired' => fake()->randomElement([true, false]),
        ];
    }
}
