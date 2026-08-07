<?php

namespace Tests\Feature;

use App\Models\KnowledgeAuditLog;
use App\Models\KnowledgeItem;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 5 (docs/adr.md ADR-035, build order) — AUDIT-8's read-only viewer.
 * No new schema; this only queries `knowledge_audit_logs`, populated since
 * Phase 2 by AuditLogService.
 */
class AuditLogTest extends TestCase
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

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    public function test_agent_is_forbidden(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->agent($organization))->getJson('/api/leader/audit-log')->assertForbidden();
    }

    public function test_leader_sees_only_their_own_organizations_logs(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);
        $itemA = KnowledgeItem::factory()->create(['organization_id' => $orgA->id]);
        $itemB = KnowledgeItem::factory()->create(['organization_id' => $orgB->id]);
        KnowledgeAuditLog::factory()->create([
            'organization_id' => $orgA->id, 'user_id' => $leaderA->id,
            'action' => 'created', 'auditable_type' => KnowledgeItem::class, 'auditable_id' => $itemA->id,
        ]);
        KnowledgeAuditLog::factory()->create([
            'organization_id' => $orgB->id, 'user_id' => $this->leader($orgB)->id,
            'action' => 'created', 'auditable_type' => KnowledgeItem::class, 'auditable_id' => $itemB->id,
        ]);

        $response = $this->actingAs($leaderA)->getJson('/api/leader/audit-log')->assertOk();

        $orgIds = collect($response->json('audit_logs.data'))->pluck('organization_id')->unique()->all();
        $this->assertSame([$orgA->id], $orgIds);
    }

    public function test_filters_by_action_user_and_entity_type(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $otherLeader = $this->leader($organization);
        $item = KnowledgeItem::factory()->create(['organization_id' => $organization->id]);

        $published = KnowledgeAuditLog::factory()->create([
            'organization_id' => $organization->id, 'user_id' => $leader->id,
            'action' => 'published', 'auditable_type' => KnowledgeItem::class, 'auditable_id' => $item->id,
        ]);
        KnowledgeAuditLog::factory()->create([
            'organization_id' => $organization->id, 'user_id' => $leader->id,
            'action' => 'archived', 'auditable_type' => KnowledgeItem::class, 'auditable_id' => $item->id,
        ]);
        KnowledgeAuditLog::factory()->create([
            'organization_id' => $organization->id, 'user_id' => $otherLeader->id,
            'action' => 'published', 'auditable_type' => KnowledgeItem::class, 'auditable_id' => $item->id,
        ]);

        $response = $this->actingAs($leader)
            ->getJson("/api/leader/audit-log?action=published&user_id={$leader->id}")
            ->assertOk();

        $ids = collect($response->json('audit_logs.data'))->pluck('id')->all();
        $this->assertSame([$published->id], $ids);
    }

    public function test_response_includes_distinct_filter_options(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $item = KnowledgeItem::factory()->create(['organization_id' => $organization->id]);
        KnowledgeAuditLog::factory()->create([
            'organization_id' => $organization->id, 'user_id' => $leader->id,
            'action' => 'published', 'auditable_type' => KnowledgeItem::class, 'auditable_id' => $item->id,
        ]);

        $response = $this->actingAs($leader)->getJson('/api/leader/audit-log')->assertOk();

        $this->assertContains('published', $response->json('filters.actions'));
        $this->assertContains(
            KnowledgeItem::class,
            collect($response->json('filters.entity_types'))->pluck('value')->all()
        );
    }
}
