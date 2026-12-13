<?php

namespace Tests\Feature;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\Organization;
use App\Models\User;
use App\Services\KnowledgeChunkingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class KnowledgeDeadlineTest extends TestCase
{
    use RefreshDatabase;

    private function member(Organization $org, string $role): User
    {
        return User::factory()->create(['organization_id' => $org->id, 'role' => $role, 'status' => 'active']);
    }

    private function newRule(User $leader, int $days = 14): int
    {
        return $this->actingAs($leader)->postJson('/api/leader/knowledge-items', [
            'title' => 'Fictional Plan renewal',
            'renewal_receipt_days' => $days,
            'approved_content' => 'This is not a trusted deadline',
            'question_variations' => 'How long before renewal?',
            'customer_response_example' => 'Renewal confirmed',
            'language' => 'en',
        ])->assertCreated()->json('knowledge_item.id');
    }

    public function test_published_version_owns_dates_and_drafts_do_not_replace_it(): void
    {
        Http::preventStrayRequests();
        Http::fake([]);
        $org = Organization::factory()->create();
        $leader = $this->member($org, 'leader');
        $agent = $this->member($org, 'agent');
        $id = $this->newRule($leader);
        $this->actingAs($agent)->getJson('/api/knowledge-deadlines')->assertOk()->assertJsonCount(0, 'items');
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$id}/publish")->assertOk();
        $item = KnowledgeItem::withoutGlobalScopes()->findOrFail($id);
        $version = $item->currentVersion;
        $this->assertStringContainsString('14 calendar days', $version->approved_content);
        $this->assertNull($version->customer_response_example);
        $this->assertNull($version->question_variations);
        $this->assertTrue(app(KnowledgeChunkingService::class)->rebuildIfServing($version));
        $this->assertFalse(KnowledgeChunk::query()->where('knowledge_version_id', $version->id)->exists());
        $this->actingAs($agent)->postJson('/api/retrieve', ['query' => 'How long before renewal?'])
            ->assertOk()->assertJsonPath('gatekeeper_match', false)->assertJsonCount(0, 'chunks');

        $check = "/api/knowledge-deadlines/{$id}/check";
        $facts = ['version_id' => $version->id, 'policy_expires_on' => '2027-01-10'];
        $this->getJson('/api/knowledge-deadlines')->assertOk()->assertJsonPath('items.0.minimum_days', 14);
        $this->postJson($check, $facts + ['agent_sent_on' => '2026-12-23'])->assertOk()
            ->assertJsonPath('status', 'missing_dates')->assertJsonPath('missing.0', 'provider_received_on')
            ->assertJsonPath('latest_receipt_on', '2026-12-27');
        $this->postJson($check, $facts + ['provider_received_on' => '2026-12-27'])->assertOk()
            ->assertJsonPath('status', 'timing_met')->assertJsonPath('actual_days', 14)->assertJsonPath('source.version_id', $version->id)
            ->assertJsonPath('latest_receipt_on', '2026-12-27');
        $this->postJson($check, $facts + ['provider_received_on' => '2026-12-28'])->assertOk()->assertJsonPath('status', 'timing_not_met');
        $this->postJson($check, ['version_id' => $version->id, 'policy_expires_on' => '2028-03-14'])
            ->assertOk()->assertJsonPath('status', 'missing_dates')->assertJsonPath('latest_receipt_on', '2028-02-29');
        $this->postJson($check, ['version_id' => $version->id, 'provider_received_on' => '2028-02-29'])
            ->assertOk()->assertJsonPath('latest_receipt_on', null)->assertJsonPath('missing.0', 'policy_expires_on');
        $this->postJson($check, $facts + ['provider_received_on' => '2026-02-29'])->assertUnprocessable()->assertJsonValidationErrors('provider_received_on');
        $this->postJson($check, $facts + ['provider_received_on' => ['2026-12-27']])->assertUnprocessable()->assertJsonValidationErrors('provider_received_on');

        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$id}", [
            'title' => 'Wrong policy label', 'renewal_receipt_days' => 15,
        ])->assertUnprocessable();
        $this->actingAs($leader)->putJson("/api/leader/knowledge-items/{$id}", ['renewal_receipt_days' => 15])->assertOk();
        $this->actingAs($agent)->postJson($check, $facts + ['provider_received_on' => '2026-12-27'])->assertOk()->assertJsonPath('status', 'timing_met');
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$id}/publish")->assertOk();
        $this->actingAs($agent)->postJson($check, $facts)->assertConflict();
        $this->getJson('/api/knowledge-deadlines')->assertOk()->assertJsonPath('items.0.minimum_days', 15);
        $this->postJson($check, ['version_id' => $item->fresh()->current_version_id, 'provider_received_on' => '2026-12-27', 'policy_expires_on' => '2027-01-10'])
            ->assertOk()->assertJsonPath('status', 'timing_not_met')->assertJsonPath('latest_receipt_on', '2026-12-26');
        $this->actingAs($leader)->postJson("/api/leader/knowledge-items/{$id}/unpublish")->assertOk();
        $this->actingAs($agent)->postJson($check, $facts)->assertNotFound();
        $this->getJson('/api/knowledge-deadlines')->assertOk()->assertJsonCount(0, 'items');
        Http::assertNothingSent();
    }

    public function test_sharing_scope_and_existing_role_governance_are_preserved(): void
    {
        Http::preventStrayRequests();
        Http::fake([]);
        $group = KnowledgeSharingGroup::create(['name' => 'Fictional group']);
        $org = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $sibling = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $outside = Organization::factory()->create();
        $this->getJson('/api/knowledge-deadlines')->assertUnauthorized();
        $leader = $this->member($org, 'leader');
        $id = $this->newRule($leader, 0);
        $this->postJson("/api/leader/knowledge-items/{$id}/publish")->assertOk();
        $versionId = KnowledgeItem::findOrFail($id)->current_version_id;
        $payload = ['version_id' => $versionId, 'policy_expires_on' => '2027-01-10', 'provider_received_on' => '2027-01-10'];
        $this->actingAs($this->member($sibling, 'leader'))->getJson('/api/knowledge-deadlines')->assertOk()->assertJsonPath('items.0.id', $id);
        $this->postJson("/api/knowledge-deadlines/{$id}/check", $payload)->assertOk()->assertJsonPath('status', 'timing_met')->assertJsonPath('latest_receipt_on', '2027-01-10');
        $this->putJson("/api/leader/knowledge-items/{$id}", ['renewal_receipt_days' => 19])->assertNotFound();
        $this->actingAs($this->member($outside, 'agent'))->getJson('/api/knowledge-deadlines')->assertOk()->assertJsonCount(0, 'items');
        $this->postJson("/api/knowledge-deadlines/{$id}/check", $payload)->assertNotFound();
    }

    public function test_a_regular_document_is_not_silently_replaced_with_a_deadline(): void
    {
        $leader = $this->member(Organization::factory()->create(), 'leader');
        $id = $this->actingAs($leader)->postJson('/api/leader/knowledge-items', [
            'title' => 'Legacy', 'approved_content' => 'Ordinary FAQ content.',
        ])->assertCreated()->json('knowledge_item.id');
        $this->putJson("/api/leader/knowledge-items/{$id}", ['renewal_receipt_days' => 14])->assertUnprocessable();
        $this->getJson("/api/leader/knowledge-items/{$id}")->assertOk()->assertJsonPath('latest_version.approved_content', 'Ordinary FAQ content.');
    }

    public function test_the_picker_returns_bounded_pages_without_repeating_sources(): void
    {
        Http::preventStrayRequests();
        Http::fake([]);
        $org = Organization::factory()->create();
        $leader = $this->member($org, 'leader');
        $agent = $this->member($org, 'agent');
        $ids = [];
        foreach (range(1, 27) as $unused) {
            $id = $this->newRule($leader);
            $this->postJson("/api/leader/knowledge-items/{$id}/publish")->assertOk();
            $ids[] = $id;
        }
        $page = $this->actingAs($agent)->getJson('/api/knowledge-deadlines')
            ->assertOk()->assertJsonCount(25, 'items')->assertJsonPath('next_after_id', $ids[24])->json();
        $tail = $this->getJson('/api/knowledge-deadlines?after_id='.$page['next_after_id'])
            ->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('next_after_id', null)->json();
        $this->assertSame($ids, array_column([...$page['items'], ...$tail['items']], 'id'));
        Http::assertNothingSent();
    }
}
