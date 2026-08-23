<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\ReRankerLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-038 follow-up #52 — POST /api/messages/{message}/re-ranker-log,
 * called from Next.js's completion.ts after() spot on every reRankChunks()
 * verdict, sufficient or insufficient.
 */
class ReRankerLogTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'question_text' => 'Kenapa kita digalakan untuk mengambil hibah?',
            'model' => 'deepseek-chat',
            'sufficient' => true,
            'relevant_chunk_indices' => [0, 2],
            'reasoning' => 'Chunks 0 and 2 both explain hibah recommendations.',
            'chunk_similarity_scores' => [0.58, 0.41, 0.56, 0.3, 0.22],
        ], $overrides);
    }

    public function test_agent_can_record_a_sufficient_verdict(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $response = $this->actingAs($agent)
            ->postJson("/api/messages/{$message->id}/re-ranker-log", $this->payload())
            ->assertCreated();

        $log = ReRankerLog::first();
        $this->assertSame($organization->id, $log->organization_id);
        $this->assertSame($message->id, $log->message_id);
        $this->assertTrue($log->sufficient);
        $this->assertSame([0, 2], $log->relevant_chunk_indices);
        $this->assertSame([0.58, 0.41, 0.56, 0.3, 0.22], $log->chunk_similarity_scores);
        $response->assertJsonPath('re_ranker_log.id', $log->id);
    }

    public function test_agent_can_record_an_insufficient_verdict(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $this->actingAs($agent)
            ->postJson("/api/messages/{$message->id}/re-ranker-log", $this->payload([
                'sufficient' => false,
                'relevant_chunk_indices' => [],
                'reasoning' => 'No chunk addresses a government salary-savings recommendation.',
            ]))
            ->assertCreated();

        $log = ReRankerLog::first();
        $this->assertFalse($log->sufficient);
        $this->assertSame([], $log->relevant_chunk_indices);
    }

    public function test_agent_cannot_record_a_log_on_another_agents_message(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $this->actingAs($otherAgent)
            ->postJson("/api/messages/{$message->id}/re-ranker-log", $this->payload())
            ->assertForbidden();
    }

    public function test_organization_id_is_always_the_authenticated_users_own_org(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $this->actingAs($agent)
            ->postJson("/api/messages/{$message->id}/re-ranker-log", $this->payload([
                'organization_id' => Organization::factory()->create()->id,
            ]))
            ->assertCreated();

        $this->assertSame($organization->id, ReRankerLog::first()->organization_id);
    }

    public function test_rejects_missing_required_fields(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $this->actingAs($agent)
            ->postJson("/api/messages/{$message->id}/re-ranker-log", [])
            ->assertStatus(422);
    }

    public function test_requires_authentication(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $this->postJson("/api/messages/{$message->id}/re-ranker-log", $this->payload())
            ->assertStatus(401);
    }
}
