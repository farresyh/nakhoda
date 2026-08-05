<?php

namespace Database\Factories;

use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => User::factory(),
            'type' => 'unanswered_question_created',
            'title' => fake()->sentence(),
            'body' => null,
            'link' => null,
            'unanswered_question_id' => null,
            'read_at' => null,
        ];
    }
}
