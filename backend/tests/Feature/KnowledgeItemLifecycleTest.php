<?php

namespace Tests\Feature;

use App\Jobs\ChunkKnowledgeVersion;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class KnowledgeItemLifecycleTest extends TestCase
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

    public function test_first_publication_is_stamped_once_and_survives_unpublish(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->assertNull($item->published_at, 'a draft item has never been shared');

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();
        $firstPublishedAt = $item->fresh()->published_at;
        $this->assertNotNull($firstPublishedAt, 'publishing must stamp the first publication');

        // ADR-094 — unpublish returns status to draft but must not erase the fact
        // that this item has been public; source visibility depends on it.
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/unpublish")->assertOk();
        $unpublished = $item->fresh();
        $this->assertSame('draft', $unpublished->status);
        $this->assertSame($firstPublishedAt->toIso8601String(), $unpublished->published_at->toIso8601String());

        // A later re-publish keeps the original first-publication timestamp.
        $this->travel(2)->hours();
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();
        $this->assertSame($firstPublishedAt->toIso8601String(), $item->fresh()->published_at->toIso8601String());
    }

    public function test_publishing_a_draft_item_promotes_its_one_version(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $version = $item->versions->first();

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")
            ->assertOk()
            ->assertJsonPath('knowledge_item.status', 'published')
            ->assertJsonPath('knowledge_item.current_version_id', $version->id);

        $version->refresh();
        $this->assertSame($leader->id, $version->approved_by);
        $this->assertNotNull($version->approved_at);
        $this->assertDatabaseHas('knowledge_audit_logs', ['action' => 'published', 'auditable_id' => $item->id]);
    }

    public function test_publishing_with_no_pending_changes_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")
            ->assertStatus(422);
    }

    public function test_publishing_a_pending_edit_moves_current_version_id_to_it(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");

        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", ['approved_content' => 'Edited']);
        $pendingId = $item->fresh()->pendingVersion()->id;

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")
            ->assertOk()
            ->assertJsonPath('knowledge_item.current_version_id', $pendingId);

        $this->assertNull($item->fresh()->pendingVersion());
    }

    public function test_publishing_a_pending_edit_keeps_the_superseded_chunks_until_the_replacement_is_written(): void
    {
        // The chunk job is queued, so the replacement's chunks do not exist at
        // publish time. Deleting the previous version's rows here meant a publish
        // whose job then failed (embeddings unavailable, retries spent) left the
        // item Published with no chunks at all — the assistant answered "not in
        // the knowledge base" to content that had worked a minute earlier.
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");

        $previous = $item->fresh()->currentVersion;
        KnowledgeChunk::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_version_id' => $previous->id,
        ]);

        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", ['approved_content' => 'Edited']);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();

        $this->assertSame(
            1,
            $previous->chunks()->count(),
            'the superseded chunks are the only copy until the job writes the replacement'
        );
    }

    public function test_cannot_publish_an_archived_item_directly(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $item->update(['status' => 'archived']);

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")
            ->assertStatus(422);
    }

    public function test_unpublishing_keeps_current_version_id_intact(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");
        $currentVersionId = $item->fresh()->current_version_id;

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/unpublish")
            ->assertOk()
            ->assertJsonPath('knowledge_item.status', 'draft')
            ->assertJsonPath('knowledge_item.current_version_id', $currentVersionId);

        $this->assertTrue($item->fresh()->hasBeenPublished());
    }

    public function test_cannot_unpublish_a_draft_item(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/unpublish")
            ->assertStatus(422);
    }

    public function test_leader_can_archive_a_draft_or_published_item(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $draft = $this->draftItem($organization, $leader);
        $published = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$published->id}/publish");

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$draft->id}/archive")
            ->assertOk()->assertJsonPath('knowledge_item.status', 'archived');
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$published->id}/archive")
            ->assertOk()->assertJsonPath('knowledge_item.status', 'archived');
    }

    public function test_cannot_archive_an_already_archived_item(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $item->update(['status' => 'archived']);

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/archive")
            ->assertStatus(422);
    }

    public function test_restoring_an_archived_item_lands_on_draft_not_published(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/archive");

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/restore")
            ->assertOk()
            ->assertJsonPath('knowledge_item.status', 'draft');

        // current_version_id survives the archive/restore round-trip.
        $this->assertTrue($item->fresh()->hasBeenPublished());
    }

    public function test_cannot_restore_an_item_that_is_not_archived(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/restore")
            ->assertStatus(422);
    }

    public function test_leader_can_discard_a_pending_edit(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");
        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", ['approved_content' => 'Discard me']);
        $pendingId = $item->fresh()->pendingVersion()->id;

        $this->actingAs($leader)->deleteJson("/api/leader/knowledge-items/{$item->id}/pending-version")
            ->assertOk();

        $this->assertNull($item->fresh()->pendingVersion());
        $this->assertDatabaseMissing('knowledge_versions', ['id' => $pendingId]);
    }

    public function test_discarding_with_no_pending_edit_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish");

        $this->actingAs($leader)->deleteJson("/api/leader/knowledge-items/{$item->id}/pending-version")
            ->assertStatus(422);
    }

    public function test_agent_cannot_perform_any_lifecycle_action(): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);

        $this->actingAs($agent)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertForbidden();
    }

    public function test_leader_cannot_run_lifecycle_actions_on_another_organizations_item(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);
        $leaderB = $this->leader($orgB);
        $itemB = $this->draftItem($orgB, $leaderB);

        $this->actingAs($leaderA)->postJson("/api/leader/knowledge-items/{$itemB->id}/publish")->assertNotFound();
    }

    public function test_publishing_dispatches_the_chunking_job_for_the_version_being_published(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();

        Queue::assertPushed(ChunkKnowledgeVersion::class);
    }

    public function test_republishing_hands_the_superseded_version_to_the_chunk_job(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();
        $firstVersion = $item->refresh()->currentVersion;
        KnowledgeChunk::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_version_id' => $firstVersion->id,
        ]);

        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$item->id}", [
            'title' => $item->title,
            'approved_content' => 'Updated content that creates a pending version.',
        ])->assertOk();
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();

        // The superseded version's chunks are still deleted, but by the job and
        // only after it has written the replacement — deleting them here left a
        // publish whose job then failed with nothing servable at all. This test
        // pins the hand-off; ChunkKnowledgeVersionJobTest pins the delete itself.
        Queue::assertPushed(
            ChunkKnowledgeVersion::class,
            fn (ChunkKnowledgeVersion $job) => $job->supersededVersionId === $firstVersion->id
        );
    }

    public function test_unpublishing_deletes_the_current_versions_chunks(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();
        $version = $item->refresh()->currentVersion;
        KnowledgeChunk::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_version_id' => $version->id,
        ]);

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/unpublish")->assertOk();

        $this->assertCount(0, $version->chunks()->get());
    }

    public function test_archiving_a_published_item_deletes_its_current_versions_chunks(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/publish")->assertOk();
        $version = $item->refresh()->currentVersion;
        KnowledgeChunk::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_version_id' => $version->id,
        ]);

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/archive")->assertOk();

        $this->assertCount(0, $version->chunks()->get());
    }

    public function test_archiving_a_never_published_draft_does_not_error_with_no_chunks_to_clean_up(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = $this->draftItem($organization, $leader);

        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$item->id}/archive")->assertOk();
    }
}
