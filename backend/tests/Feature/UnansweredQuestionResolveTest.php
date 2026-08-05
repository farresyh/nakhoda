<?php

namespace Tests\Feature;

use App\Jobs\ChunkKnowledgeVersion;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Product;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * POST /api/leader/unanswered-questions/{id}/resolve (docs/prd.md §8.10
 * UQ-7..10, docs/adr.md ADR-024). Queue::fake() throughout — resolveViaPublish
 * dispatches ChunkKnowledgeVersion, which would otherwise make a real,
 * billed OpenAI call (OPENAI_API_KEY leaks into the test env from .env,
 * same reasoning as KnowledgeItemLifecycleTest's setUp()).
 */
class UnansweredQuestionResolveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_mode_is_required(): void
    {
        $organization = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", [])
            ->assertStatus(422);
    }

    public function test_direct_resolution_marks_resolved_without_knowledge(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'pending_review',
        ]);

        $response = $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", [
                'mode' => 'direct',
                'resolution_answer_text' => 'This is specific to this customer, told the agent directly.',
            ])
            ->assertOk();

        $response->assertJsonPath('unanswered_question.status', 'resolved_without_knowledge');
        $this->assertDatabaseHas('unanswered_questions', [
            'id' => $question->id,
            'status' => 'resolved_without_knowledge',
            'resolution_answer_text' => 'This is specific to this customer, told the agent directly.',
        ]);
        $this->assertNotNull($question->fresh()->resolved_at);
        Queue::assertNotPushed(ChunkKnowledgeVersion::class);
    }

    public function test_direct_resolution_requires_answer_text(): void
    {
        $organization = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", ['mode' => 'direct'])
            ->assertStatus(422);
    }

    public function test_direct_resolution_notifies_the_original_agent(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", [
                'mode' => 'direct',
                'resolution_answer_text' => 'Answered directly.',
            ])
            ->assertOk();

        $notification = Notification::where('user_id', $agent->id)->first();
        $this->assertNotNull($notification);
        $this->assertSame('unanswered_question_resolved', $notification->type);
        $this->assertSame("/chat/questions/{$question->id}", $notification->link);
    }

    public function test_publish_mode_requires_pii_confirmation(): void
    {
        $organization = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", [
                'mode' => 'publish',
                'title' => 'Claims processing turnaround',
                'approved_content' => 'Claims are settled within 14 working days.',
            ])
            ->assertStatus(422);
    }

    public function test_publish_mode_creates_and_publishes_a_knowledge_item(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $product = Product::factory()->create(['organization_id' => $organization->id]);
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'pending_review',
            'question_text' => 'How long does a claim take?',
        ]);

        $response = $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", [
                'mode' => 'publish',
                'title' => 'Claims processing turnaround',
                'product_id' => $product->id,
                'approved_content' => 'Claims are settled within 14 working days.',
                'confirm_pii_removed' => true,
            ])
            ->assertOk();

        $response->assertJsonPath('unanswered_question.status', 'published_as_knowledge');
        $knowledgeItemId = $response->json('unanswered_question.knowledge_item_id');
        $this->assertNotNull($knowledgeItemId);

        $item = KnowledgeItem::find($knowledgeItemId);
        $this->assertSame('published', $item->status);
        $this->assertSame($product->id, $item->product_id);
        $this->assertSame('unanswered_question_resolution', $item->currentVersion->creation_method);
        $this->assertSame('Claims are settled within 14 working days.', $item->currentVersion->approved_content);
        // question_variations defaults to the original question text when
        // the leader doesn't supply their own (resolveViaPublish's fallback).
        $this->assertSame('How long does a claim take?', $item->currentVersion->question_variations);

        Queue::assertPushed(ChunkKnowledgeVersion::class);
    }

    public function test_publish_mode_defaults_category_and_product_from_the_question_scope(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $product = Product::factory()->create(['organization_id' => $organization->id]);
        $category = KnowledgeCategory::factory()->create(['organization_id' => $organization->id]);
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'product_id' => $product->id,
            'category_id' => $category->id,
        ]);

        $response = $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", [
                'mode' => 'publish',
                'title' => 'Claims processing turnaround',
                'approved_content' => 'Claims are settled within 14 working days.',
                'confirm_pii_removed' => true,
            ])
            ->assertOk();

        $item = KnowledgeItem::find($response->json('unanswered_question.knowledge_item_id'));
        $this->assertSame($product->id, $item->product_id);
        $this->assertSame($category->id, $item->category_id);
    }

    public function test_cannot_resolve_an_already_decided_question(): void
    {
        $organization = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $this->agent($organization)->id,
            'status' => 'rejected',
        ]);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", [
                'mode' => 'direct',
                'resolution_answer_text' => 'Too late.',
            ])
            ->assertStatus(422);
    }

    public function test_an_agent_cannot_resolve_a_question(): void
    {
        $organization = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);

        $this->actingAs($this->agent($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", [
                'mode' => 'direct',
                'resolution_answer_text' => 'x',
            ])
            ->assertStatus(403);
    }
}
