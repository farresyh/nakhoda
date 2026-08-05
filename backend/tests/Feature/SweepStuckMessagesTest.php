<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-023 #7 — the reliability backstop, slice 7. Only ever
 * touches role=assistant rows stuck in_progress past the timeout; never a
 * role=agent row, never a recently-created row still legitimately mid-retry.
 */
class SweepStuckMessagesTest extends TestCase
{
    use RefreshDatabase;

    private function conversation(): Conversation
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        return Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
    }

    public function test_marks_an_old_in_progress_assistant_message_as_sync_failed(): void
    {
        $conversation = $this->conversation();
        $message = Message::factory()->create([
            'organization_id' => $conversation->organization_id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ]);
        $message->timestamps = false;
        $message->updated_at = now()->subMinutes(10);
        $message->save();

        $this->artisan('messages:sweep-stuck')->assertSuccessful();

        $this->assertSame('sync_failed', $message->fresh()->response_status);
    }

    public function test_does_not_touch_a_recently_updated_in_progress_message(): void
    {
        $conversation = $this->conversation();
        $message = Message::factory()->create([
            'organization_id' => $conversation->organization_id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ]);

        $this->artisan('messages:sweep-stuck')->assertSuccessful();

        $this->assertSame('in_progress', $message->fresh()->response_status);
    }

    public function test_does_not_touch_an_already_answered_message(): void
    {
        $conversation = $this->conversation();
        $message = Message::factory()->create([
            'organization_id' => $conversation->organization_id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'Already answered.',
            'response_status' => 'answered',
        ]);
        $message->timestamps = false;
        $message->updated_at = now()->subMinutes(10);
        $message->save();

        $this->artisan('messages:sweep-stuck')->assertSuccessful();

        $this->assertSame('answered', $message->fresh()->response_status);
    }

    public function test_does_not_touch_a_stale_agent_role_message(): void
    {
        // role=agent messages never carry response_status at all (only
        // assistant rows are write-ahead) — this guards against a future
        // regression that accidentally sets it on the wrong role.
        $conversation = $this->conversation();
        $message = Message::factory()->create([
            'organization_id' => $conversation->organization_id,
            'conversation_id' => $conversation->id,
            'role' => 'agent',
            'content' => 'A question.',
            'response_status' => null,
        ]);
        $message->timestamps = false;
        $message->updated_at = now()->subMinutes(10);
        $message->save();

        $this->artisan('messages:sweep-stuck')->assertSuccessful();

        $this->assertNull($message->fresh()->response_status);
    }
}
