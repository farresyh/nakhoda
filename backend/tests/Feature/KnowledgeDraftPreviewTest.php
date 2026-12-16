<?php

namespace Tests\Feature;

use App\Jobs\ChunkKnowledgeVersion;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\Organization;
use App\Models\User;
use App\Services\KnowledgeChunkingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class KnowledgeDraftPreviewTest extends TestCase
{
    use RefreshDatabase;

    private function member(Organization $org, string $role): User
    {
        return User::factory()->create(['organization_id' => $org->id, 'role' => $role, 'status' => 'active']);
    }

    private function createDraft(User $leader, array $fields = []): string
    {
        $id = $this->actingAs($leader)->postJson('/api/leader/knowledge-items', $fields + [
            'title' => 'Fictional Amber', 'approved_content' => 'First draft option A.',
            'is_official_fact' => true,
            'question_variations' => 'Which options?',
            'customer_response_example' => 'Synthetic wrong script.',
        ])->assertCreated()->json('knowledge_item.id');

        return "/api/leader/knowledge-items/{$id}";
    }

    private function target(string $path): array
    {
        $result = $this->getJson($path)->assertOk();

        return ['version_id' => $result->json('latest_version.id'), 'revision' => $result->json('preview_revision')];
    }

    public function test_initial_draft_and_in_place_changes_are_scoped_versioned_and_never_indexed(): void
    {
        Http::preventStrayRequests();
        Http::fake([]);
        $org = Organization::factory()->create();
        $leader = $this->member($org, 'leader');
        $path = $this->createDraft($leader);
        $old = $this->target($path);
        $this->postJson($path.'/draft-preview', $old)->assertOk()
            ->assertJsonPath('excerpts.0.field', 'approved_content')
            ->assertJsonPath('excerpts.0.content', 'First draft option A.')
            ->assertJsonMissing(['content' => 'Synthetic wrong script.']);

        $this->putJson($path, ['approved_content' => 'Options A and B.'])->assertOk();
        $new = $this->target($path);
        $this->assertSame($old['version_id'], $new['version_id']);
        $this->assertNotSame($old['revision'], $new['revision']);
        $this->postJson($path.'/draft-preview', $old)->assertConflict();
        $this->postJson($path.'/draft-preview', $old + ['verify_only' => true])->assertConflict();
        $this->postJson($path.'/draft-preview', $new)->assertOk()->assertJsonPath('excerpts.0.content', 'Options A and B.');
        $this->postJson($path.'/draft-preview', $new + ['verify_only' => true])->assertNoContent();
        $this->actingAs($this->member($org, 'agent'))->postJson('/api/retrieve', ['query' => 'Which options?'])
            ->assertOk()->assertJsonCount(0, 'chunks')->assertJsonPath('gatekeeper_match', false);
        $this->postJson($path.'/draft-preview', $new)->assertForbidden();
        foreach (['conversations', 'messages', 'unanswered_questions', 'knowledge_chunks'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Http::assertNothingSent();
    }

    public function test_pending_revision_keeps_live_knowledge_and_shared_reader_on_v1_only(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['embedding' => array_fill(0, 1536, 0.1)]]])]);
        config(['services.openai.key' => 'synthetic-only']);
        Bus::fake([ChunkKnowledgeVersion::class]);
        $group = KnowledgeSharingGroup::create(['name' => 'Fictional group']);
        $org = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $other = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $leader = $this->member($org, 'leader');
        $outside = $this->member(Organization::factory()->create(), 'leader');
        $sibling = $this->member($other, 'leader');
        $path = $this->createDraft($leader);
        $was = $this->target($path);
        $this->postJson($path.'/publish')->assertOk();
        $this->postJson($path.'/draft-preview', $was)->assertConflict();
        $item = KnowledgeItem::findOrFail(basename($path));
        app(KnowledgeChunkingService::class)->rebuildIfServing($item->currentVersion);
        $this->putJson($path, ['approved_content' => 'Draft V2 offers A and B.'])->assertOk();
        $new = $this->target($path);
        $this->postJson($path.'/draft-preview', $new)->assertOk()->assertJsonPath('version_number', 2)
            ->assertJsonPath('excerpts.0.content', 'Draft V2 offers A and B.');
        $this->actingAs($this->member($org, 'agent'))->postJson('/api/retrieve', ['query' => 'Which options?'])
            ->assertOk()->assertJsonCount(1, 'chunks')->assertJsonPath('chunks.0.content', 'First draft option A.');
        $this->actingAs($sibling)->getJson($path)->assertOk()->assertJsonPath('preview_revision', null)
            ->assertJsonPath('pending_version', null)->assertJsonPath('latest_version.id', $was['version_id'])
            ->assertJsonPath('knowledge_item.current_version.approved_content', 'First draft option A.');
        $this->postJson($path.'/draft-preview', $new)->assertNotFound();
        $this->actingAs($outside)->postJson($path.'/draft-preview', $new)->assertNotFound();
        $this->actingAs($leader)->deleteJson($path.'/pending-version')->assertOk();
        $this->postJson($path.'/draft-preview', $new)->assertConflict();
        $this->assertSame($was['version_id'], $item->fresh()->current_version_id);
    }

    public function test_archived_structured_and_oversized_inputs_are_not_silently_previewed(): void
    {
        Http::preventStrayRequests();
        $leader = $this->member(Organization::factory()->create(), 'leader');
        $path = $this->createDraft($leader, ['approved_content' => str_repeat('x', 12001)]);
        $body = $this->target($path);
        $this->postJson($path.'/draft-preview', $body)->assertUnprocessable();
        $this->postJson($path.'/archive')->assertOk();
        $this->postJson($path.'/draft-preview', $body)->assertConflict();
        $path = $this->createDraft($leader, ['renewal_receipt_days' => 3]);
        $this->getJson($path)->assertOk()->assertJsonPath('preview_revision', null);
    }

    public function test_preview_has_a_bounded_rate_with_no_model_or_chat_side_effects(): void
    {
        $leader = $this->member(Organization::factory()->create(), 'leader');
        $path = $this->createDraft($leader);
        $body = $this->target($path);
        for ($i = 0; $i < 12; $i++) {
            $this->postJson($path.'/draft-preview', $body)->assertOk();
        }
        $this->postJson($path.'/draft-preview', $body)->assertTooManyRequests();
        $this->assertDatabaseCount('messages', 0);
    }
}
