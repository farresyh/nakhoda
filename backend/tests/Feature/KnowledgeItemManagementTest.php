<?php

namespace Tests\Feature;

use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Product;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeItemManagementTest extends TestCase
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

    public function test_leader_can_create_a_knowledge_item_with_its_first_version(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $response = $this->actingAs($leader)->postJson('/api/leader/knowledge-items', [
            'title' => 'How claims are processed',
            'approved_content' => 'Submit the claim form within 30 days...',
            'is_official_fact' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('knowledge_item.title', 'How claims are processed');
        $response->assertJsonPath('knowledge_item.status', 'draft');
        $response->assertJsonPath('knowledge_item.current_version_id', null);

        $item = KnowledgeItem::first();
        $this->assertCount(1, $item->versions);
        $this->assertTrue($item->versions->first()->is_official_fact);
        $this->assertSame('manual', $item->versions->first()->creation_method);

        $this->assertDatabaseHas('knowledge_audit_logs', [
            'action' => 'created',
            'auditable_id' => $item->id,
        ]);
    }

    public function test_creating_a_knowledge_item_rejects_invalid_language_values(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $this->actingAs($leader)->postJson('/api/leader/knowledge-items', [
            'title' => 'Test',
            'approved_content' => 'Content.',
            'language' => 'mixed',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['language']);
    }

    public function test_creating_a_knowledge_item_without_language_defaults_to_the_orgs_enabled_language(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        SystemSetting::factory()->create([
            'organization_id' => $organization->id,
            'enabled_languages' => ['en'],
        ]);

        $response = $this->actingAs($leader)->postJson('/api/leader/knowledge-items', [
            'title' => 'Test',
            'approved_content' => 'Content.',
        ])->assertCreated();

        $item = KnowledgeItem::find($response->json('knowledge_item.id'));
        $this->assertSame('en', $item->versions->first()->language);
    }

    public function test_creating_a_knowledge_item_requires_title_and_content(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $this->actingAs($leader)->postJson('/api/leader/knowledge-items', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'approved_content']);
    }

    public function test_leader_cannot_assign_another_organizations_category_or_product(): void
    {
        $organization = Organization::factory()->create();
        $otherOrg = Organization::factory()->create();
        $leader = $this->leader($organization);
        $foreignCategory = KnowledgeCategory::factory()->create(['organization_id' => $otherOrg->id]);
        $foreignProduct = Product::factory()->create(['organization_id' => $otherOrg->id]);

        $this->actingAs($leader)->postJson('/api/leader/knowledge-items', [
            'title' => 'Test',
            'approved_content' => 'Content',
            'category_id' => $foreignCategory->id,
            'product_id' => $foreignProduct->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['category_id', 'product_id']);
    }

    public function test_leader_can_list_search_and_filter_knowledge_items(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $this->createItemWithVersion($organization, $leader, 'How claims work', status: 'draft');
        $this->createItemWithVersion($organization, $leader, 'Premium payment options', status: 'published');

        $this->actingAs($leader)->getJson('/api/leader/knowledge-items?search=claims')
            ->assertOk()
            ->assertJsonCount(1, 'knowledge_items.data')
            ->assertJsonPath('knowledge_items.data.0.title', 'How claims work');

        $this->actingAs($leader)->getJson('/api/leader/knowledge-items?status=published')
            ->assertOk()
            ->assertJsonCount(1, 'knowledge_items.data')
            ->assertJsonPath('knowledge_items.data.0.title', 'Premium payment options');
    }

    public function test_leader_can_filter_knowledge_items_by_language_and_source_type(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        // Published item, language ms, manual — current_version_id set.
        $published = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'title' => 'Bagaimana tuntutan diproses',
            'status' => 'published',
            'created_by' => $leader->id,
        ]);
        $publishedVersion = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $published->id,
            'version_number' => 1,
            'language' => 'ms',
            'creation_method' => 'manual',
            'created_by' => $leader->id,
        ]);
        $published->update(['current_version_id' => $publishedVersion->id]);

        // Never-published draft, language en, ai_knowledge_builder —
        // current_version_id stays null (ADR-021 #1), the exact case a naive
        // join on current_version_id would silently drop from the filter.
        $draft = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'title' => 'Draft from AI builder',
            'status' => 'draft',
            'created_by' => $leader->id,
        ]);
        KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $draft->id,
            'version_number' => 1,
            'language' => 'en',
            'creation_method' => 'ai_knowledge_builder',
            'created_by' => $leader->id,
        ]);

        $this->actingAs($leader)->getJson('/api/leader/knowledge-items?language=ms')
            ->assertOk()
            ->assertJsonCount(1, 'knowledge_items.data')
            ->assertJsonPath('knowledge_items.data.0.title', 'Bagaimana tuntutan diproses');

        $this->actingAs($leader)->getJson('/api/leader/knowledge-items?language=en')
            ->assertOk()
            ->assertJsonCount(1, 'knowledge_items.data')
            ->assertJsonPath('knowledge_items.data.0.title', 'Draft from AI builder');

        $this->actingAs($leader)->getJson('/api/leader/knowledge-items?source_type=ai_knowledge_builder')
            ->assertOk()
            ->assertJsonCount(1, 'knowledge_items.data')
            ->assertJsonPath('knowledge_items.data.0.title', 'Draft from AI builder');

        $this->actingAs($leader)->getJson('/api/leader/knowledge-items?source_type=manual')
            ->assertOk()
            ->assertJsonCount(1, 'knowledge_items.data')
            ->assertJsonPath('knowledge_items.data.0.title', 'Bagaimana tuntutan diproses');
    }

    public function test_editing_a_draft_item_updates_its_single_version_in_place(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->createItemWithVersion($organization, $leader, 'Draft item', status: 'draft');

        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", [
            'approved_content' => 'Updated content',
        ])->assertOk();

        $item->refresh();
        $this->assertCount(1, $item->versions);
        $this->assertSame('Updated content', $item->versions->first()->approved_content);
    }

    public function test_first_edit_of_a_published_item_creates_a_pending_version(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->createItemWithVersion($organization, $leader, 'Published item', status: 'published');

        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", [
            'approved_content' => 'A pending edit',
        ])->assertOk();

        $item->refresh();
        $this->assertCount(2, $item->versions);
        // current_version_id must NOT move — the old version stays live for agents (KNOW-5/ADR-021 #1).
        $this->assertNotNull($item->current_version_id);
        $pending = $item->pendingVersion();
        $this->assertNotNull($pending);
        $this->assertSame('A pending edit', $pending->approved_content);
        $this->assertNotSame($item->current_version_id, $pending->id);
    }

    public function test_second_edit_of_a_published_item_updates_the_same_pending_version(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->createItemWithVersion($organization, $leader, 'Published item', status: 'published');

        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", ['approved_content' => 'First edit']);
        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", ['approved_content' => 'Second edit']);

        $item->refresh();
        $this->assertCount(2, $item->versions);
        $this->assertSame('Second edit', $item->pendingVersion()->approved_content);
    }

    public function test_pending_version_inherits_untouched_fields_from_the_current_version(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->createItemWithVersion($organization, $leader, 'Published item', status: 'published', contentType: 'product_fact');

        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", [
            'approved_content' => 'Only content changed',
        ])->assertOk();

        $this->assertTrue($item->refresh()->pendingVersion()->is_official_fact);
    }

    public function test_leader_cannot_edit_an_archived_item(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->createItemWithVersion($organization, $leader, 'Archived item', status: 'archived');

        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", [
            'approved_content' => 'Should not apply',
        ])->assertStatus(422);
    }

    public function test_leader_can_delete_a_never_published_draft_item(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->createItemWithVersion($organization, $leader, 'Draft item', status: 'draft');

        $this->actingAs($leader)->deleteJson("/api/leader/knowledge-items/{$item->id}")->assertOk();

        $this->assertSoftDeleted($item);
        $this->assertDatabaseHas('knowledge_audit_logs', ['action' => 'deleted', 'auditable_id' => $item->id]);
    }

    public function test_leader_cannot_delete_an_item_that_was_ever_published(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->createItemWithVersion($organization, $leader, 'Was published', status: 'draft');
        // Simulate having been published at some point, then unpublished back to draft.
        $item->update(['current_version_id' => $item->versions->first()->id]);

        $this->actingAs($leader)->deleteJson("/api/leader/knowledge-items/{$item->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('knowledge_items', ['id' => $item->id, 'deleted_at' => null]);
    }

    public function test_agent_cannot_manage_knowledge_items(): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        $this->actingAs($agent)->getJson('/api/leader/knowledge-items')->assertForbidden();
    }

    public function test_leader_cannot_see_edit_or_delete_another_organizations_knowledge_item(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);
        $leaderB = $this->leader($orgB);
        $itemB = $this->createItemWithVersion($orgB, $leaderB, 'Org B item', status: 'draft');

        $this->actingAs($leaderA)->getJson('/api/leader/knowledge-items')
            ->assertOk()
            ->assertJsonCount(0, 'knowledge_items.data');

        $this->actingAs($leaderA)->getJson("/api/leader/knowledge-items/{$itemB->id}")->assertNotFound();
        $this->actingAs($leaderA)->putJson("/api/leader/knowledge-items/{$itemB->id}", ['approved_content' => 'x'])->assertNotFound();
        $this->actingAs($leaderA)->deleteJson("/api/leader/knowledge-items/{$itemB->id}")->assertNotFound();
    }

    private function createItemWithVersion(
        Organization $organization,
        User $leader,
        string $title,
        string $status = 'draft',
        string $contentType = 'general',
    ): KnowledgeItem {
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'title' => $title,
            'status' => $status,
            'created_by' => $leader->id,
        ]);

        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'version_number' => 1,
            'is_official_fact' => $contentType === 'product_fact',
            'created_by' => $leader->id,
        ]);

        if ($status !== 'draft') {
            $item->update(['current_version_id' => $version->id]);
        }

        return $item->refresh();
    }
}
