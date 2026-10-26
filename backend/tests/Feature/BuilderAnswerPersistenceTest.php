<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ADR-097 — the two AI builder modes are a producer of assistant turns with no
 * retrieval and no sources at all, so they cannot use ADR-093's write-ahead
 * then versioned-completion path (which requires at least one visible source).
 * Their answer is therefore born complete and terminal, and only in those two
 * modes.
 *
 * Regression this pins: `POST /api/conversations/{id}/messages` used to reject
 * every builder reply with a 422, so the Knowledge Builder chat showed
 * "Could not save the message." while the provider call had already been paid
 * for (production, 2026-10-26).
 */
class BuilderAnswerPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function conversation(string $mode): array
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);

        $conversation = Conversation::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => $mode,
        ]);

        return [$agent, $conversation];
    }

    public function test_knowledge_builder_can_create_a_terminal_assistant_answer_with_content(): void
    {
        [$agent, $conversation] = $this->conversation('knowledge_builder');

        $response = $this->actingAs($agent)
            ->postJson("/api/conversations/{$conversation->id}/messages", [
                'role' => 'assistant',
                'content' => 'Boleh terangkan sedikit lagi tentang produk yang dimaksudkan?',
                'response_status' => 'answered',
            ])
            ->assertCreated();

        $this->assertSame('answered', $response->json('message.response_status'));
        $this->assertSame(
            'Boleh terangkan sedikit lagi tentang produk yang dimaksudkan?',
            $response->json('message.content')
        );

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'response_status' => 'answered',
        ]);
    }

    public function test_scenario_builder_can_create_a_terminal_assistant_answer_with_content(): void
    {
        [$agent, $conversation] = $this->conversation('scenario_builder');

        $this->actingAs($agent)
            ->postJson("/api/conversations/{$conversation->id}/messages", [
                'role' => 'assistant',
                'content' => 'Apa nama prospek dan berapa umur dia?',
                'response_status' => 'answered',
            ])
            ->assertCreated();
    }

    public function test_builder_answer_creation_rejects_blank_content(): void
    {
        [$agent, $conversation] = $this->conversation('knowledge_builder');

        $this->actingAs($agent)
            ->postJson("/api/conversations/{$conversation->id}/messages", [
                'role' => 'assistant',
                'content' => "  \n\t ",
                'response_status' => 'answered',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('content');

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_builder_does_not_gain_any_other_terminal_status_on_create(): void
    {
        foreach (['canned', 'blocked', 'insufficient', 'disambiguation', 'sync_failed', 'web_search_answered'] as $status) {
            [$agent, $conversation] = $this->conversation('knowledge_builder');

            $this->actingAs($agent)
                ->postJson("/api/conversations/{$conversation->id}/messages", [
                    'role' => 'assistant',
                    'content' => 'Some content.',
                    'response_status' => $status,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('response_status');
        }
    }

    public function test_chat_conversation_still_rejects_an_answered_row_born_with_content(): void
    {
        [$agent, $conversation] = $this->conversation('knowledge_assistant');

        $this->actingAs($agent)
            ->postJson("/api/conversations/{$conversation->id}/messages", [
                'role' => 'assistant',
                'content' => 'An answer that must arrive through completion.',
                'response_status' => 'answered',
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_builder_write_ahead_rows_are_still_allowed(): void
    {
        [$agent, $conversation] = $this->conversation('knowledge_builder');

        $this->actingAs($agent)
            ->postJson("/api/conversations/{$conversation->id}/messages", [
                'role' => 'assistant',
                'content' => null,
                'response_status' => 'in_progress',
            ])
            ->assertCreated();
    }

    public function test_agent_rows_in_a_builder_conversation_cannot_carry_a_status(): void
    {
        [$agent, $conversation] = $this->conversation('knowledge_builder');

        $this->actingAs($agent)
            ->postJson("/api/conversations/{$conversation->id}/messages", [
                'role' => 'agent',
                'content' => 'Draf item ini untuk saya.',
                'response_status' => 'answered',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('response_status');
    }
}
