<?php

namespace Tests\Feature;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class KnowledgeItemVersionHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // publish() now dispatches ChunkKnowledgeVersion (docs/adr.md
        // ADR-023 #5) — faked here so tests never make a real OpenAI call
        // (OPENAI_API_KEY leaks through into the test env from .env, since
        // phpunit.xml doesn't blank it).
        Queue::fake();
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    private function draftItem(Organization $organization, User $leader): KnowledgeItem
    {
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'status' => 'draft',
            'created_by' => $leader->id,
        ]);
        KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'version_number' => 1,
            'created_by' => $leader->id,
        ]);

        return $item->refresh();
    }

    public function test_a_never_published_drafts_one_version_is_labelled_draft(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);

        $this->actingAs($leader)->getJson("/api/leader/knowledge-items/{$item->id}/versions")
            ->assertOk()
            ->assertJsonCount(1, 'versions')
            ->assertJsonPath('versions.0.state', 'draft');
    }

    public function test_the_live_version_is_labelled_current_with_no_pending_edit(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");

        $this->actingAs($leader)->getJson("/api/leader/knowledge-items/{$item->id}/versions")
            ->assertOk()
            ->assertJsonCount(1, 'versions')
            ->assertJsonPath('versions.0.state', 'current');
    }

    public function test_a_pending_edit_and_its_superseded_predecessor_are_labelled_correctly(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");
        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", ['approved_content' => 'edit']);

        $response = $this->actingAs($leader)->getJson("/api/leader/knowledge-items/{$item->id}/versions")
            ->assertOk()
            ->assertJsonCount(2, 'versions');

        // Ordered by version_number desc — newest (pending) first.
        $response->assertJsonPath('versions.0.state', 'pending');
        $response->assertJsonPath('versions.0.version_number', 2);
        $response->assertJsonPath('versions.1.state', 'current');
        $response->assertJsonPath('versions.1.version_number', 1);
    }

    public function test_a_version_superseded_by_a_republish_is_labelled_superseded(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");
        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", ['approved_content' => 'edit']);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");

        $response = $this->actingAs($leader)->getJson("/api/leader/knowledge-items/{$item->id}/versions")->assertOk();

        $response->assertJsonPath('versions.0.state', 'current');
        $response->assertJsonPath('versions.0.version_number', 2);
        $response->assertJsonPath('versions.1.state', 'superseded');
        $response->assertJsonPath('versions.1.version_number', 1);
    }

    public function test_agent_cannot_view_version_history(): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);

        $this->actingAs($agent)->getJson("/api/leader/knowledge-items/{$item->id}/versions")->assertForbidden();
    }

    public function test_leader_cannot_view_another_organizations_version_history(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);
        $itemB = $this->draftItem($orgB, $this->leader($orgB));

        $this->actingAs($leaderA)->getJson("/api/leader/knowledge-items/{$itemB->id}/versions")->assertNotFound();
    }
}
