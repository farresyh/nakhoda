<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnansweredQuestion>
 */
class UnansweredQuestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'conversation_id' => null,
            'message_id' => null,
            'agent_id' => User::factory(),
            'question_text' => fake()->sentence().'?',
            'scope' => 'all',
            'product_id' => null,
            'category_id' => null,
            'status' => 'pending_review',
            'assigned_to' => null,
            'similar_question_count' => 0,
            'best_match_id' => null,
            'best_match_similarity' => null,
            'merged_into_id' => null,
            'knowledge_item_id' => null,
            'resolution_answer_text' => null,
            'resolved_by' => null,
            'resolved_at' => null,
            // 1536 dims to match text-embedding-3-small — mt_rand, not
            // fake()->randomFloat(), same reasoning as KnowledgeChunkFactory.
            'embedding' => array_map(fn () => mt_rand(-1000, 1000) / 1000, range(1, 1536)),
        ];
    }
}
