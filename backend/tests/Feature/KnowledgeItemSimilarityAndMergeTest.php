<?php

namespace Tests\Feature;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\SourceDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeItemSimilarityAndMergeTest extends TestCase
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

    public function test_similar_finds_an_item_with_overlapping_title(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $existing = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => $leader->id,
            'title' => 'Claims processing SOP',
        ]);
        $draft = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => $leader->id,
            'title' => 'Claims processing SOP',
        ]);

        $response = $this->actingAs($leader)->getJson("/api/leader/knowledge-items/{$draft->id}/similar");

        $response->assertOk();
        $ids = collect($response->json('similar_items'))->pluck('id');
        $this->assertTrue($ids->contains($existing->id));
    }

    public function test_similar_excludes_itself(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => $leader->id,
            'title' => 'Unique title here',
        ]);

        $response = $this->actingAs($leader)->getJson("/api/leader/knowledge-items/{$item->id}/similar");

        $response->assertOk();
        $ids = collect($response->json('similar_items'))->pluck('id');
        $this->assertFalse($ids->contains($item->id));
    }

    public function test_merge_into_creates_a_pending_version_on_the_target_and_deletes_the_source_draft(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $target = KnowledgeItem::factory()->create(['organization_id' => $organization->id, 'created_by' => $leader->id]);
        $targetVersion = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $target->id,
            'version_number' => 1,
            'approved_content' => 'Old content',
            'created_by' => $leader->id,
        ]);
        $target->update(['current_version_id' => $targetVersion->id, 'status' => 'published']);

        $sourceDocument = SourceDocument::factory()->create(['organization_id' => $organization->id, 'uploaded_by' => $leader->id, 'status' => 'extracted']);
        $draft = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => $leader->id,
            'source_document_id' => $sourceDocument->id,
        ]);
        KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $draft->id,
            'version_number' => 1,
            'approved_content' => 'New content from the document',
            'created_by' => $leader->id,
        ]);

        $response = $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$draft->id}/merge-into/{$target->id}");

        $response->assertOk();
        $target->refresh();
        $this->assertSame('published', $target->status);
        // Merging edits a published item -> creates a pending version, never
        // touches current_version_id directly (ADR-021 #1).
        $this->assertSame($targetVersion->id, $target->current_version_id);
        $pending = $target->pendingVersion();
        $this->assertNotNull($pending);
        $this->assertSame('New content from the document', $pending->approved_content);

        // The merged-away draft is deleted (never published, ADR-021 #3).
        $this->assertSoftDeleted($draft);

        // Target inherits the draft's source_document_id since it had none of its own.
        $this->assertSame($sourceDocument->id, $target->source_document_id);
    }

    public function test_merge_into_refuses_a_source_that_has_already_been_published(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $target = KnowledgeItem::factory()->create(['organization_id' => $organization->id, 'created_by' => $leader->id]);
        $alreadyPublished = KnowledgeItem::factory()->create(['organization_id' => $organization->id, 'created_by' => $leader->id]);
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $alreadyPublished->id,
            'version_number' => 1,
            'created_by' => $leader->id,
        ]);
        $alreadyPublished->update(['current_version_id' => $version->id]);

        $response = $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$alreadyPublished->id}/merge-into/{$target->id}");

        $response->assertStatus(422);
        $this->assertDatabaseHas('knowledge_items', ['id' => $alreadyPublished->id]);
    }
}
