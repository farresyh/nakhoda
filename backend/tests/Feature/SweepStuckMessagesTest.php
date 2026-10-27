<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Services\MessageTransitions;
use App\Services\MessageWriter;
use Illuminate\Console\Scheduling\Schedule;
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
        // ADR-098 — the window is measured from created_at (the one clock
        // nothing legitimately moves); the fixture states that precondition.
        $message->created_at = now()->subMinutes(10);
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

    /**
     * ADR-098 — the window is measured from `created_at`, the one clock nothing
     * legitimately moves. The sweep and the outcome report must agree on which
     * row is "past the window"; before this they used different columns and
     * agreed only by accident.
     */
    public function test_sweeps_an_old_row_even_when_updated_at_was_touched(): void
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
        $message->created_at = now()->subMinutes(10);
        $message->updated_at = now();
        $message->save();

        $this->artisan('messages:sweep-stuck')->assertSuccessful();

        $this->assertSame('sync_failed', $message->fresh()->response_status);
    }

    /**
     * ADR-098 — one unreadable candidate must not abort the whole convergence
     * run: messages hard-delete with their conversation, so a row can vanish
     * between the sweep's SELECT and its lock.
     */
    public function test_a_candidate_deleted_before_the_lock_does_not_abort_the_run(): void
    {
        $conversation = $this->conversation();
        $message = Message::factory()->create([
            'organization_id' => $conversation->organization_id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ]);

        $writer = app(MessageWriter::class);
        $message->delete();

        $this->assertFalse($writer->failStuck($message, 5));
    }

    /**
     * ADR-098 — the writable lifetime of a turn is the request budget (240 s)
     * plus the bounded failure marker (~30 s). The sweep must never become
     * eligible inside that window, or it can flip a row that is still writing
     * and the late answered write is then rejected as a conflict.
     */
    public function test_the_sweep_window_outlives_the_longest_possible_turn_write(): void
    {
        $this->assertGreaterThan(240 + 30, MessageTransitions::STUCK_AFTER_MINUTES * 60);
    }

    /**
     * A row that cannot be converged is exactly the incident this command exists
     * for. Reporting success while skipping rows meant the one mechanism that
     * makes a failed turn visible reported health during a mass outage.
     */
    public function test_it_fails_the_run_when_a_row_cannot_be_converged(): void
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
        $message->created_at = now()->subMinutes(10);
        $message->updated_at = now()->subMinutes(10);
        $message->save();

        $writer = \Mockery::mock(MessageWriter::class);
        $writer->shouldReceive('failStuck')->once()->andThrow(new \RuntimeException('lock timeout'));
        $this->app->instance(MessageWriter::class, $writer);

        $this->artisan('messages:sweep-stuck')->assertFailed();
    }

    /**
     * The scheduler path was the silent one: the command had no onFailure and a
     * skipped row still exited 0, so nothing was recorded anywhere but a
     * warning line. Laravel implements onFailure() as a then()-callback, so the
     * marker lives in afterCallbacks.
     */
    public function test_the_sweep_is_scheduled_and_carries_its_own_marker(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'messages:sweep-stuck'));

        $this->assertNotNull($event, 'the convergence path must actually run');
        $this->assertSame('*/5 * * * *', $event->expression);

        $callbacks = (new \ReflectionProperty($event, 'afterCallbacks'))->getValue($event);
        $this->assertNotEmpty($callbacks, 'a scheduled failure must leave a marker');
    }
}
