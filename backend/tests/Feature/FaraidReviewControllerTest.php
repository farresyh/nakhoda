<?php

namespace Tests\Feature;

use App\Models\FaraidCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-058 — VERIFIED_INTERNAL reviewer workflow. The review queue
 * is the first leader-only, org-scoped (not owner-scoped) Faraid surface —
 * a deliberate exception to the owner privacy bar (a leader reviews another
 * member's case) while tenant isolation stays enforced by the global
 * OrganizationScope.
 */
class FaraidReviewControllerTest extends TestCase
{
    use RefreshDatabase;

    private function org(array $modules = ['faraid_calculator']): Organization
    {
        return Organization::factory()->create(['enabled_modules' => $modules]);
    }

    private function user(Organization $organization, string $role = 'agent'): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function createCalculatedCase(User $user): int
    {
        return $this->actingAs($user)
            ->postJson('/api/faraid/calculate', [
                'deceased_gender' => 'MALE',
                'heirs' => [
                    ['type' => 'WIFE', 'count' => 1],
                    ['type' => 'SON', 'count' => 1],
                ],
            ])
            ->assertCreated()
            ->json('case.id');
    }

    private function createReviewRequiredCase(User $user): int
    {
        return $this->actingAs($user)
            ->postJson('/api/faraid/calculate', [
                'deceased_gender' => 'MALE',
                'heirs' => [
                    ['type' => 'SON', 'count' => 1, 'impediment_type' => 'MURDER', 'impediment_determination' => 'DISPUTED'],
                ],
            ])
            ->assertCreated()
            ->json('case.id');
    }

    public function test_agent_cannot_access_review_queue_or_verify(): void
    {
        $organization = $this->org();
        $agent = $this->user($organization);
        $caseId = $this->createCalculatedCase($agent);

        $this->actingAs($agent)->getJson('/api/faraid/review-queue')->assertForbidden();

        $this->actingAs($agent)
            ->postJson("/api/faraid/cases/{$caseId}/verify", ['review_note' => 'nope'])
            ->assertForbidden();
    }

    public function test_review_queue_requires_the_module(): void
    {
        $organization = Organization::factory()->create(['enabled_modules' => []]);
        $leader = $this->user($organization, 'leader');

        $this->actingAs($leader)->getJson('/api/faraid/review-queue')->assertForbidden();
    }

    public function test_review_queue_lists_org_wide_eligible_cases_with_review_required_first(): void
    {
        $organization = $this->org();
        $leader = $this->user($organization, 'leader');
        $agentA = $this->user($organization);
        $agentB = $this->user($organization);

        $this->createCalculatedCase($agentA);   // status=calculated
        $reviewRequiredId = $this->createReviewRequiredCase($agentB); // status=review_required

        $response = $this->actingAs($leader)->getJson('/api/faraid/review-queue')->assertOk();

        $cases = $response->json('faraid_cases.data');
        $this->assertCount(2, $cases);
        // review_required first (the "needs a human" queue), then calculated.
        $this->assertSame('review_required', $cases[0]['status']);
        $this->assertSame($reviewRequiredId, $cases[0]['id']);
        $this->assertSame('calculated', $cases[1]['status']);
    }

    public function test_review_queue_excludes_draft_verified_and_unlocked_cases(): void
    {
        $organization = $this->org();
        $leader = $this->user($organization, 'leader');
        $agent = $this->user($organization);

        $calculatedId = $this->createCalculatedCase($agent);

        // Draft (never locked) — directly created, no snapshot.
        $draft = FaraidCase::create([
            'organization_id' => $organization->id,
            'owner_id' => $agent->id,
            'case_number' => 'FRD-DRAFT-1',
            'status' => 'draft',
            'deceased_gender' => 'MALE',
        ]);

        // Verified — verify the calculated one, then it must leave the queue.
        $this->actingAs($leader)
            ->postJson("/api/faraid/cases/{$calculatedId}/verify", ['review_note' => 'Semak siap'])
            ->assertOk();

        $cases = $this->actingAs($leader)->getJson('/api/faraid/review-queue')->json('faraid_cases.data');
        $ids = array_column($cases, 'id');
        $this->assertNotContains($calculatedId, $ids);
        $this->assertNotContains($draft->id, $ids);
    }

    public function test_leader_can_verify_a_case_they_do_not_own(): void
    {
        $organization = $this->org();
        $leader = $this->user($organization, 'leader');
        $agent = $this->user($organization);
        $caseId = $this->createCalculatedCase($agent);

        $response = $this->actingAs($leader)
            ->postJson("/api/faraid/cases/{$caseId}/verify", ['review_note' => 'Pecahan disemak lawan sumber, betul.'])
            ->assertOk();

        $response->assertJsonPath('faraid_case.status', 'verified_internal');
        $response->assertJsonPath('faraid_case.reviewed_by', $leader->id);
        $response->assertJsonPath('faraid_case.reviewed_by_name', $leader->name);
        $response->assertJsonPath('faraid_case.review_note', 'Pecahan disemak lawan sumber, betul.');
        $this->assertNotNull($response->json('faraid_case.reviewed_at'));

        $case = FaraidCase::find($caseId);
        // Snapshot untouched (immutable) — verification attests, never rewrites.
        $this->assertCount(1, $case->snapshots);
        $this->assertSame('verified_internal', $case->status);
    }

    public function test_verify_rejects_unlocked_draft_case(): void
    {
        $organization = $this->org();
        $leader = $this->user($organization, 'leader');
        $agent = $this->user($organization);

        $draft = FaraidCase::create([
            'organization_id' => $organization->id,
            'owner_id' => $agent->id,
            'case_number' => 'FRD-DRAFT-1',
            'status' => 'draft',
            'deceased_gender' => 'MALE',
        ]);

        $this->actingAs($leader)
            ->postJson("/api/faraid/cases/{$draft->id}/verify", [])
            ->assertStatus(422);
    }

    public function test_verify_rejects_an_already_verified_case(): void
    {
        $organization = $this->org();
        $leader = $this->user($organization, 'leader');
        $agent = $this->user($organization);
        $caseId = $this->createCalculatedCase($agent);

        $this->actingAs($leader)->postJson("/api/faraid/cases/{$caseId}/verify", [])->assertOk();

        $this->actingAs($leader)
            ->postJson("/api/faraid/cases/{$caseId}/verify", [])
            ->assertStatus(422);
    }

    public function test_relock_clears_verification_and_recomputes_status(): void
    {
        $organization = $this->org(['faraid_calculator', 'faraid_estate']);
        $leader = $this->user($organization, 'leader');
        $agent = $this->user($organization);

        // 1B draft-then-lock flow so lock() is reachable for the re-lock.
        $caseId = $this->actingAs($agent)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE'])
            ->json('faraid_case.id');
        $this->actingAs($agent)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [['type' => 'SON', 'count' => 1]],
        ])->assertOk();
        $this->actingAs($agent)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $this->actingAs($leader)
            ->postJson("/api/faraid/cases/{$caseId}/verify", ['review_note' => 'sah'])
            ->assertOk();

        $case = FaraidCase::find($caseId);
        $this->assertSame('verified_internal', $case->status);
        $this->assertNotNull($case->reviewed_at);

        // Agent resolves a financial fact, re-locks → verification stamp gone,
        // status recomputed from the engine.
        $this->actingAs($agent)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $case->refresh();
        $this->assertSame('calculated', $case->status);
        $this->assertNull($case->reviewed_by);
        $this->assertNull($case->reviewed_at);
        $this->assertNull($case->review_note);
        $this->assertCount(2, $case->snapshots);
    }

    public function test_cross_org_leader_cannot_see_or_verify_another_orgs_case(): void
    {
        $orgA = $this->org();
        $orgB = $this->org();
        $agentA = $this->user($orgA);
        $leaderB = $this->user($orgB, 'leader');
        $caseId = $this->createCalculatedCase($agentA);

        // Org B's leader sees an empty queue (global scope enforces isolation).
        $queue = $this->actingAs($leaderB)->getJson('/api/faraid/review-queue')->json('faraid_cases.data');
        $this->assertSame([], $queue);

        // And can never bind Org A's case at all — 404, not 403 (no leak).
        $this->actingAs($leaderB)
            ->postJson("/api/faraid/cases/{$caseId}/verify", [])
            ->assertNotFound();
    }
}
