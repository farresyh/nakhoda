<?php

namespace Tests\Feature;

use App\Models\KnowledgeCategory;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    public function test_leader_can_create_list_and_update_a_category(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $create = $this->actingAs($leader)->postJson('/api/leader/knowledge-categories', [
            'name' => 'Claims',
        ]);

        $create->assertCreated();
        $create->assertJsonPath('knowledge_category.name', 'Claims');
        $create->assertJsonPath('knowledge_category.status', 'active');

        $categoryId = $create->json('knowledge_category.id');

        $this->actingAs($leader)->getJson('/api/leader/knowledge-categories')
            ->assertOk()
            ->assertJsonPath('knowledge_categories.0.id', $categoryId);

        $this->actingAs($leader)->putJson("/api/leader/knowledge-categories/{$categoryId}", [
            'name' => 'Claims & Payouts',
        ])
            ->assertOk()
            ->assertJsonPath('knowledge_category.name', 'Claims & Payouts');
    }

    public function test_new_categories_append_to_the_end_of_sort_order(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        KnowledgeCategory::factory()->create(['organization_id' => $organization->id, 'sort_order' => 5]);

        $response = $this->actingAs($leader)->postJson('/api/leader/knowledge-categories', [
            'name' => 'New Category',
        ]);

        $response->assertJsonPath('knowledge_category.sort_order', 6);
    }

    public function test_leader_can_reorder_categories(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $first = KnowledgeCategory::factory()->create(['organization_id' => $organization->id, 'sort_order' => 0]);
        $second = KnowledgeCategory::factory()->create(['organization_id' => $organization->id, 'sort_order' => 1]);

        $this->actingAs($leader)->postJson('/api/leader/knowledge-categories/reorder', [
            'ordered_ids' => [$second->id, $first->id],
        ])->assertOk();

        $this->assertSame(0, $second->fresh()->sort_order);
        $this->assertSame(1, $first->fresh()->sort_order);
    }

    public function test_agent_cannot_manage_categories(): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);

        $this->actingAs($agent)->getJson('/api/leader/knowledge-categories')->assertForbidden();
    }

    public function test_leader_cannot_see_modify_or_reorder_another_organizations_category(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);
        $categoryB = KnowledgeCategory::factory()->create(['organization_id' => $orgB->id, 'sort_order' => 0]);

        $this->actingAs($leaderA)->getJson('/api/leader/knowledge-categories')
            ->assertOk()
            ->assertJsonCount(0, 'knowledge_categories');

        $this->actingAs($leaderA)->putJson("/api/leader/knowledge-categories/{$categoryB->id}", [
            'name' => 'Hijacked',
        ])->assertNotFound();

        // Sneaking a foreign ID into a reorder payload must silently no-op, not leak or error.
        $this->actingAs($leaderA)->postJson('/api/leader/knowledge-categories/reorder', [
            'ordered_ids' => [$categoryB->id],
        ])->assertOk();

        $this->assertSame(0, $categoryB->fresh()->sort_order);
    }
}
