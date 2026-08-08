<?php

namespace Tests\Feature;

use App\Models\AnswerFeedback;
use App\Models\Conversation;
use App\Models\KnowledgeAuditLog;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Product;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\RoleplayTrainingType;
use App\Models\SourceDocument;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 9 Slice 3 (docs/adr.md ADR-037) — org-isolation + sharing-boundary
 * matrix. Two boundaries: (a) plain isolation — org A can't read org B's
 * data for non-shared resources, (b) ADR-030 sharing correctness — within a
 * sharing group, only knowledge_items/products/knowledge_categories share
 * (published/active only); everything else stays strictly siloed even
 * between sibling orgs.
 */
class SharingBoundaryMatrixTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader', 'status' => 'active',
        ]);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent', 'status' => 'active',
        ]);
    }

    // ══ Plain isolation — no sharing group ═══════════════════════════

    public function test_cannot_read_another_orgs_conversations(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $conversation = Conversation::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
            'mode' => 'knowledge_assistant',
        ]);

        $this->actingAs($this->agent($orgA))
            ->getJson("/api/conversations/{$conversation->id}")
            ->assertNotFound();
    }

    public function test_cannot_list_another_orgs_conversations(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        Conversation::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
        ]);

        $response = $this->actingAs($this->agent($orgA))
            ->getJson('/api/conversations')
            ->assertOk();

        $this->assertEmpty($response->json('conversations.data'));
    }

    public function test_cannot_send_message_to_another_orgs_conversation(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $conversation = Conversation::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
        ]);

        $this->actingAs($this->agent($orgA))
            ->postJson("/api/conversations/{$conversation->id}/messages", ['content' => 'test'])
            ->assertNotFound();
    }

    public function test_cannot_read_another_orgs_roleplay_session(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $session = RoleplaySession::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
            'status' => 'active',
        ]);

        $this->actingAs($this->agent($orgA))
            ->getJson("/api/roleplay-sessions/{$session->id}")
            ->assertNotFound();
    }

    public function test_cannot_list_another_orgs_roleplay_sessions(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        RoleplaySession::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->agent($orgA))
            ->getJson('/api/roleplay-sessions')
            ->assertOk();

        $this->assertEmpty($response->json('data'));
    }

    public function test_cannot_read_another_orgs_notification(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $notification = Notification::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $this->leader($orgB)->id,
            'type' => 'test',
            'title' => 'test',
        ]);

        $this->actingAs($this->agent($orgA))
            ->putJson("/api/notifications/{$notification->id}/read")
            ->assertNotFound();
    }

    public function test_cannot_list_another_orgs_notifications(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        Notification::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $this->leader($orgB)->id,
            'type' => 'test',
            'title' => 'test',
        ]);

        $response = $this->actingAs($this->agent($orgA))
            ->getJson('/api/notifications')
            ->assertOk();

        $this->assertEmpty($response->json('notifications.data'));
    }

    public function test_cannot_read_another_orgs_audit_log(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        KnowledgeAuditLog::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $this->leader($orgB)->id,
            'action' => 'created',
            'auditable_type' => KnowledgeItem::class,
            'auditable_id' => 1,
        ]);

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/audit-log')
            ->assertOk();

        $this->assertEmpty($response->json('audit_logs.data'));
    }

    public function test_cannot_see_another_orgs_agent_in_team_list(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $this->agent($orgB);

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/agents')
            ->assertOk();

        // Org A's team list should only contain its own users
        $this->assertCount(0, $response->json('agents'));
    }

    public function test_cannot_access_another_orgs_source_document(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $doc = SourceDocument::factory()->create([
            'organization_id' => $orgB->id,
            'status' => 'extracted',
        ]);

        $this->actingAs($this->leader($orgA))
            ->getJson("/api/leader/source-documents/{$doc->id}")
            ->assertNotFound();
    }

    public function test_cannot_read_unanswered_question_from_another_org(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
            'status' => 'pending_review',
        ]);

        $this->actingAs($this->leader($orgA))
            ->getJson("/api/leader/unanswered-questions/{$question->id}")
            ->assertNotFound();
    }

    // ══ Sharing-group silos — non-shared resources ══════════════════

    private function groupedOrgs(): array
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $orgA = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $orgB = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);

        return [$orgA, $orgB];
    }

    public function test_unanswered_questions_are_siloed_within_a_sharing_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
            'status' => 'pending_review',
        ]);

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/unanswered-questions')
            ->assertOk();

        $ids = collect($response->json('unanswered_questions.data'))->pluck('id');
        $this->assertFalse($ids->contains($question->id),
            'Unanswered questions must not leak across sharing-group sibling orgs'
        );
    }

    public function test_answer_feedback_is_siloed_within_a_sharing_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();

        $orgBAgent = $this->agent($orgB);
        $orgBConv = Conversation::factory()->create([
            'organization_id' => $orgB->id, 'agent_id' => $orgBAgent->id,
        ]);
        $orgBMsg = Message::factory()->create([
            'organization_id' => $orgB->id,
            'conversation_id' => $orgBConv->id,
            'role' => 'assistant',
            'response_status' => 'answered',
        ]);
        AnswerFeedback::factory()->create([
            'organization_id' => $orgB->id,
            'message_id' => $orgBMsg->id,
            'feedback_type' => 'incorrect',
            'review_status' => 'pending',
        ]);

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/answer-feedback')
            ->assertOk();

        $this->assertEmpty($response->json('answer_feedback.data'),
            'Answer feedback must not leak across sharing-group sibling orgs'
        );
    }

    public function test_conversations_are_siloed_within_a_sharing_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        Conversation::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
        ]);

        $response = $this->actingAs($this->agent($orgA))
            ->getJson('/api/conversations')
            ->assertOk();

        $this->assertEmpty($response->json('conversations.data'),
            'Conversations must not leak across sharing-group sibling orgs'
        );
    }

    public function test_roleplay_sessions_are_siloed_within_a_sharing_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        RoleplaySession::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->agent($orgA))
            ->getJson('/api/roleplay-sessions')
            ->assertOk();

        $this->assertEmpty($response->json('data'),
            'Roleplay sessions must not leak across sharing-group sibling orgs'
        );
    }

    public function test_audit_logs_are_siloed_within_a_sharing_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        KnowledgeAuditLog::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $this->leader($orgB)->id,
            'action' => 'created',
            'auditable_type' => KnowledgeItem::class,
            'auditable_id' => 1,
        ]);

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/audit-log')
            ->assertOk();

        $this->assertEmpty($response->json('audit_logs.data'),
            'Audit logs must not leak across sharing-group sibling orgs'
        );
    }

    public function test_users_are_siloed_within_a_sharing_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $this->agent($orgB);

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/agents')
            ->assertOk();

        $this->assertCount(0, $response->json('agents'),
            'Users must not leak across sharing-group sibling orgs'
        );
    }

    public function test_notifications_are_siloed_within_a_sharing_group(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        Notification::factory()->create([
            'organization_id' => $orgB->id,
            'user_id' => $this->agent($orgB)->id,
            'type' => 'test',
            'title' => 'test',
        ]);

        $response = $this->actingAs($this->agent($orgA))
            ->getJson('/api/notifications')
            ->assertOk();

        $this->assertEmpty($response->json('notifications.data'),
            'Notifications must not leak across sharing-group sibling orgs'
        );
    }
}
