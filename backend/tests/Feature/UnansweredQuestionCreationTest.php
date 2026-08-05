<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Product;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * POST /api/unanswered-questions (docs/prd.md §8.10 UQ-1/UQ-2, docs/adr.md
 * ADR-024 #2). Real pgvector grouping (ADR-024 #3) only ever runs on pgsql
 * (guarded in UnansweredQuestionController::findBestMatch, same carve-out
 * as RetrievalController) — these tests exercise validation, org isolation,
 * the best-effort embedding failure path, and the leader notification
 * fan-out, all against sqlite. Real grouping needs a manual real-Postgres
 * check, same as RetrievalTest's precedent.
 */
class UnansweredQuestionCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openai.key' => 'test-key']);
    }

    // Deliberately not in setUp() — Http::fake() resolves the *first*
    // registered pattern that matches, not the last (confirmed empirically
    // via tinker), so a per-test call here (rather than a blanket one in
    // setUp) is what lets test_question_is_still_created_when_the_embedding_call_fails
    // register its own 500 response without a success stub already
    // occupying that pattern.
    private function fakeSuccessfulEmbedding(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response([
                'data' => [['embedding' => array_fill(0, 1536, 0.1)]],
            ]),
        ]);
    }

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

    public function test_question_text_is_required(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->agent($organization))
            ->postJson('/api/unanswered-questions', [])
            ->assertStatus(422);
    }

    public function test_agent_can_create_an_unanswered_question(): void
    {
        $this->fakeSuccessfulEmbedding();
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/unanswered-questions', ['question_text' => 'How long does a claim take?'])
            ->assertStatus(201);

        $response->assertJsonPath('unanswered_question.question_text', 'How long does a claim take?');
        $response->assertJsonPath('unanswered_question.status', 'pending_review');
        $this->assertDatabaseHas('unanswered_questions', [
            'organization_id' => $organization->id,
            'question_text' => 'How long does a claim take?',
            'status' => 'pending_review',
        ]);
    }

    public function test_creating_a_question_notifies_every_leader_in_the_organization(): void
    {
        $this->fakeSuccessfulEmbedding();
        $organization = Organization::factory()->create();
        $leaderA = $this->leader($organization);
        $leaderB = $this->leader($organization);
        $otherOrgLeader = $this->leader(Organization::factory()->create());

        $this->actingAs($this->agent($organization))
            ->postJson('/api/unanswered-questions', ['question_text' => 'How long does a claim take?'])
            ->assertStatus(201);

        $this->assertSame(1, Notification::where('user_id', $leaderA->id)->count());
        $this->assertSame(1, Notification::where('user_id', $leaderB->id)->count());
        $this->assertSame(0, Notification::where('user_id', $otherOrgLeader->id)->count());

        $notification = Notification::where('user_id', $leaderA->id)->first();
        $this->assertSame('unanswered_question_created', $notification->type);
        $this->assertNull($notification->read_at);
    }

    public function test_notification_link_points_to_the_leader_detail_page(): void
    {
        $this->fakeSuccessfulEmbedding();
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/unanswered-questions', ['question_text' => 'How long does a claim take?'])
            ->assertStatus(201);

        $questionId = $response->json('unanswered_question.id');
        $notification = Notification::where('user_id', $leader->id)->first();

        $this->assertSame("/leader/unanswered-questions/{$questionId}", $notification->link);
        $this->assertSame($questionId, $notification->unanswered_question_id);
    }

    public function test_no_leaders_in_the_organization_means_no_notifications_are_created(): void
    {
        $this->fakeSuccessfulEmbedding();
        $organization = Organization::factory()->create();

        $this->actingAs($this->agent($organization))
            ->postJson('/api/unanswered-questions', ['question_text' => 'How long does a claim take?'])
            ->assertStatus(201);

        $this->assertSame(0, Notification::count());
    }

    public function test_a_conversation_id_from_another_organization_is_rejected(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $foreignConversation = Conversation::factory()->create([
            'organization_id' => $orgB->id,
            'agent_id' => $this->agent($orgB)->id,
        ]);

        $this->actingAs($this->agent($orgA))
            ->postJson('/api/unanswered-questions', [
                'question_text' => 'anything',
                'conversation_id' => $foreignConversation->id,
            ])
            ->assertStatus(422);
    }

    public function test_scope_product_with_a_product_id_from_another_organization_is_rejected(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $foreignProduct = Product::factory()->create(['organization_id' => $orgB->id]);

        $this->actingAs($this->agent($orgA))
            ->postJson('/api/unanswered-questions', [
                'question_text' => 'anything',
                'scope' => 'product',
                'product_id' => $foreignProduct->id,
            ])
            ->assertStatus(422);
    }

    public function test_question_is_still_created_when_the_embedding_call_fails(): void
    {
        // UQ-1 is Mandatory, grouping (UQ-3) is Important — a failed
        // embedding call must never block the record itself
        // (docs/adr.md ADR-024 #3, migration note).
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'boom'], 500)]);
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->agent($organization))
            ->postJson('/api/unanswered-questions', ['question_text' => 'How long does a claim take?'])
            ->assertStatus(201);

        $questionId = $response->json('unanswered_question.id');
        $this->assertNull(UnansweredQuestion::find($questionId)->embedding);
    }

    public function test_organization_scope_still_applies_to_the_created_row(): void
    {
        $this->fakeSuccessfulEmbedding();
        $organization = Organization::factory()->create();
        $this->actingAs($this->agent($organization))
            ->postJson('/api/unanswered-questions', ['question_text' => 'anything'])
            ->assertStatus(201);

        $this->actingAs($this->agent(Organization::factory()->create()));

        $this->assertCount(0, UnansweredQuestion::all());
    }
}
