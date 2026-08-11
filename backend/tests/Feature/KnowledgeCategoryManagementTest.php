<?php

namespace Tests\Feature;

use App\Models\KnowledgeCategory;
use App\Models\KnowledgeSharingGroup;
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

    /**
     * Regression — reorder()'s response query used to be a plain
     * ::orderBy()->get() (OrganizationScope-only), which dropped every
     * sibling-org shared category from the response. The frontend's
     * setCategories(updated) then wiped them from the list until a manual
     * refresh re-fetched via index(). Found live via a real iOS Simulator
     * session, 2026-08-11.
     */
    public function test_reorder_response_still_includes_shared_categories_from_sibling_org(): void
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $orgA = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $orgB = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $leaderA = $this->leader($orgA);

        $ownFirst = KnowledgeCategory::factory()->create(['organization_id' => $orgA->id, 'sort_order' => 0, 'status' => 'active']);
        $ownSecond = KnowledgeCategory::factory()->create(['organization_id' => $orgA->id, 'sort_order' => 1, 'status' => 'active']);
        $shared = KnowledgeCategory::factory()->create(['organization_id' => $orgB->id, 'sort_order' => 0, 'status' => 'active']);

        $response = $this->actingAs($leaderA)->postJson('/api/leader/knowledge-categories/reorder', [
            'ordered_ids' => [$ownSecond->id, $ownFirst->id],
        ]);

        $response->assertOk();
        $response->assertJsonCount(3, 'knowledge_categories');
        $ids = collect($response->json('knowledge_categories'))->pluck('id');
        $this->assertTrue($ids->contains($shared->id));
    }
}
