<?php

namespace Database\Factories;

use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MessageSource>
 */
class MessageSourceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'message_id' => Message::factory(),
            'knowledge_version_id' => KnowledgeVersion::factory(),
            'chunk_source_field' => 'approved_content',
            'chunk_index' => 0,
            'similarity_score' => fake()->randomFloat(4, 0, 1),
        ];
    }
}
