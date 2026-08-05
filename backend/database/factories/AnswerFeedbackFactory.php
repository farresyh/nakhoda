<?php

namespace Database\Factories;

use App\Models\AnswerFeedback;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnswerFeedback>
 */
class AnswerFeedbackFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'message_id' => Message::factory(),
            'agent_id' => User::factory(),
            'feedback_type' => 'helpful',
            'reason' => null,
            'review_status' => 'pending',
            'reviewed_by' => null,
            'reviewed_at' => null,
        ];
    }
}
