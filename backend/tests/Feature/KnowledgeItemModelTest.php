<?php

namespace Tests\Feature;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeItemModelTest extends TestCase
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

    public function test_organization_scope_filters_knowledge_items(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);

        KnowledgeItem::factory()->create(['organization_id' => $orgA->id, 'created_by' => $leaderA->id]);
        KnowledgeItem::factory()->create(['organization_id' => $orgB->id, 'created_by' => $this->leader($orgB)->id]);

        $this->actingAs($leaderA);

        $this->assertCount(1, KnowledgeItem::all());
    }

    public function test_organization_scope_filters_knowledge_versions(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);
        $leaderB = $this->leader($orgB);

        $itemA = KnowledgeItem::factory()->create(['organization_id' => $orgA->id, 'created_by' => $leaderA->id]);
        $itemB = KnowledgeItem::factory()->create(['organization_id' => $orgB->id, 'created_by' => $leaderB->id]);
        KnowledgeVersion::factory()->create([
            'organization_id' => $orgA->id,
            'knowledge_item_id' => $itemA->id,
            'created_by' => $leaderA->id,
        ]);
        KnowledgeVersion::factory()->create([
            'organization_id' => $orgB->id,
            'knowledge_item_id' => $itemB->id,
            'created_by' => $leaderB->id,
        ]);

        $this->actingAs($leaderA);

        $this->assertCount(1, KnowledgeVersion::all());
    }

    public function test_creating_a_knowledge_item_auto_fills_organization_id(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $this->actingAs($leader);

        $item = KnowledgeItem::create([
            'title' => 'How claims work',
            'created_by' => $leader->id,
        ]);

        $this->assertSame($organization->id, $item->organization_id);
    }

    public function test_pending_version_is_null_for_a_never_published_draft(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => $leader->id,
            'current_version_id' => null,
        ]);
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'created_by' => $leader->id,
        ]);

        // A fresh draft's one version isn't "pending" anything — there's no
        // live version yet for it to be pending against.
        $this->assertNull($item->fresh()->pendingVersion());
        $this->assertSame($version->id, $item->fresh()->latestVersion()->id);
    }

    public function test_pending_version_is_null_when_current_version_is_the_latest(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = KnowledgeItem::factory()->create(['organization_id' => $organization->id, 'created_by' => $leader->id]);
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'version_number' => 1,
            'created_by' => $leader->id,
        ]);
        $item->update(['current_version_id' => $version->id, 'status' => 'published']);

        $this->assertNull($item->fresh()->pendingVersion());
    }

    public function test_pending_version_returns_the_latest_non_current_version(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = KnowledgeItem::factory()->create(['organization_id' => $organization->id, 'created_by' => $leader->id]);
        $published = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'version_number' => 1,
            'created_by' => $leader->id,
        ]);
        $item->update(['current_version_id' => $published->id, 'status' => 'published']);

        $draft = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'version_number' => 2,
            'created_by' => $leader->id,
        ]);

        $pending = $item->fresh()->pendingVersion();

        $this->assertNotNull($pending);
        $this->assertSame($draft->id, $pending->id);
    }

    public function test_has_been_published_reflects_current_version_id_regardless_of_current_status(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $draftItem = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => $leader->id,
            'current_version_id' => null,
        ]);

        $this->assertFalse($draftItem->hasBeenPublished());

        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $draftItem->id,
            'created_by' => $leader->id,
        ]);
        // Unpublish (published -> draft) never clears current_version_id (ADR-021 #1) —
        // hasBeenPublished() must stay true even while status is currently 'draft'.
        $draftItem->update(['current_version_id' => $version->id, 'status' => 'draft']);

        $this->assertTrue($draftItem->fresh()->hasBeenPublished());
    }

    public function test_soft_deleting_a_knowledge_item_does_not_delete_its_versions(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = KnowledgeItem::factory()->create(['organization_id' => $organization->id, 'created_by' => $leader->id]);
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'created_by' => $leader->id,
        ]);

        $item->delete();

        $this->assertSoftDeleted($item);
        $this->assertDatabaseHas('knowledge_versions', ['id' => $version->id]);
    }
}
