<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 0 (docs/adr.md ADR-024 #11) — org-isolation, auto-fill, and the
 * nullOnDelete/self-FK decisions for the two models new in Phase 5.
 * Creation-endpoint/grouping/notification-trigger behavior is later slices.
 */
class Phase5SchemaTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    public function test_organization_scope_filters_unanswered_questions(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        UnansweredQuestion::factory()->create(['organization_id' => $orgA->id, 'agent_id' => $this->agent($orgA)->id]);
        UnansweredQuestion::factory()->create(['organization_id' => $orgB->id, 'agent_id' => $this->agent($orgB)->id]);

        $this->actingAs($this->agent($orgA));

        $this->assertCount(1, UnansweredQuestion::all());
    }

    public function test_creating_an_unanswered_question_auto_fills_organization_id(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $this->actingAs($agent);

        $question = UnansweredQuestion::create([
            'agent_id' => $agent->id,
            'question_text' => 'How long does a claim take?',
        ]);

        $this->assertSame($organization->id, $question->organization_id);
    }

    public function test_an_unanswered_question_defaults_to_pending_review(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $question = UnansweredQuestion::create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'question_text' => 'How long does a claim take?',
        ]);

        // DB-level default, not reflected onto the in-memory model without a
        // re-fetch — same convention as every other defaulted enum in this
        // codebase (Phase4SchemaTest's answer_feedback.review_status case).
        $this->assertSame('pending_review', $question->fresh()->status);
    }

    public function test_deleting_a_conversation_nullifies_the_unanswered_questions_it_produced(): void
    {
        // ADR-024's schema note — conversation_id is nullOnDelete, not
        // cascadeOnDelete, since an agent deleting their own conversation
        // (CONV-2) must never erase the leader-facing record of the gap.
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'conversation_id' => $conversation->id,
        ]);

        $conversation->delete();

        $this->assertDatabaseHas('unanswered_questions', ['id' => $question->id, 'conversation_id' => null]);
    }

    public function test_deleting_a_matched_question_nullifies_best_match_id_on_the_row_pointing_to_it(): void
    {
        // ADR-024 #3 — self-referencing FK, nullOnDelete so a deleted match
        // candidate doesn't take the row that referenced it down too.
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $existing = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $newer = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'best_match_id' => $existing->id,
            'best_match_similarity' => 0.91,
        ]);

        $existing->delete();

        $this->assertDatabaseHas('unanswered_questions', ['id' => $newer->id, 'best_match_id' => null]);
    }

    public function test_merged_into_id_survives_as_a_marker_not_a_status_value(): void
    {
        // ADR-024 #4 — merge doesn't invent a 7th status; merged_into_id is
        // the marker, status is left whatever it already was.
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $target = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $source = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'pending_review',
            'merged_into_id' => $target->id,
        ]);

        $this->assertSame('pending_review', $source->fresh()->status);
        $this->assertSame($target->id, $source->fresh()->merged_into_id);
    }

    public function test_unanswered_question_embedding_round_trips_through_the_vector_cast(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $vector = array_fill(0, 1536, 0.25);

        $question = UnansweredQuestion::create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'question_text' => 'How long does a claim take?',
            'embedding' => $vector,
        ]);

        $this->assertSame($vector, $question->fresh()->embedding->toArray());
    }

    public function test_organizations_leaders_helper_only_returns_leader_role_users(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $this->agent($organization);

        $leaders = $organization->leaders()->get();

        $this->assertCount(1, $leaders);
        $this->assertSame($leader->id, $leaders->first()->id);
    }

    public function test_organization_scope_filters_notifications(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        Notification::factory()->create(['organization_id' => $orgA->id, 'user_id' => $this->leader($orgA)->id]);
        Notification::factory()->create(['organization_id' => $orgB->id, 'user_id' => $this->leader($orgB)->id]);

        $this->actingAs($this->leader($orgA));

        $this->assertCount(1, Notification::all());
    }

    public function test_a_notification_defaults_to_unread(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $notification = Notification::create([
            'organization_id' => $organization->id,
            'user_id' => $leader->id,
            'type' => 'unanswered_question_created',
            'title' => 'New unanswered question',
        ]);

        $this->assertNull($notification->read_at);
    }

    public function test_deleting_a_user_cascades_to_their_notifications(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $notification = Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leader->id]);

        $leader->delete();

        $this->assertDatabaseMissing('notifications', ['id' => $notification->id]);
    }

    public function test_users_app_notifications_relation_reads_the_custom_table_not_laravels_builtin(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leader->id]);

        $this->assertCount(1, $leader->appNotifications);
    }

    public function test_organization_scope_filters_system_settings_unanswered_threshold(): void
    {
        $organization = Organization::factory()->create();

        $settings = SystemSetting::create(['organization_id' => $organization->id]);

        $this->assertNull($settings->unanswered_similarity_threshold);
    }
}
