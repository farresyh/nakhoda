<?php

namespace Tests\Feature;

use App\Models\FaraidCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-061 — Release 2 Munasakhat endpoint (PRD-faraid.md §20).
 * Covers POST /api/faraid/cases/{parent}/munasakhat: the linked-cases data
 * architecture (#3/#10), the auto-created child draft + INHERITED_ENTITLEMENT
 * asset snapped from the parent's latest snapshot (#7/#8/#9), and every
 * guard the ADR locks: named-mode parent (#5), locked + final parent (#6),
 * eligible + unique entitlement (#11), protected inherited asset (#13), and
 * blocked parent deletion (#12).
 */
class FaraidMunasakhatControllerTest extends TestCase
{
    use RefreshDatabase;

    private function orgWithSettlementEnabled(): Organization
    {
        return Organization::factory()->create([
            'enabled_modules' => ['faraid_calculator', 'faraid_estate', 'faraid_settlement'],
        ]);
    }

    private function user(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    /**
     * Builds a locked, final, named-mode parent case with a known eligible
     * named heir, ready for munasakhat. Returns [caseId, heirId].
     *
     * Named setup (ADR-060): deceased MALE, wife Siti (1/8), son Ahmad
     * (7/12), daughter Fatimah (7/24) — all ELIGIBLE with money amounts.
     */
    private function createLockedNamedParent(User $user): array
    {
        $organization = $user->organization;

        $caseId = $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE', 'mode' => 'named'])
            ->assertCreated()
            ->json('faraid_case.id');

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'named_heirs' => [
                ['type' => 'WIFE', 'name' => 'Siti', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
                ['type' => 'SON', 'name' => 'Ahmad', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
                ['type' => 'DAUGHTER', 'name' => 'Fatimah', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
            ],
            'assets' => [
                ['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 495_000_00, 'estate_status' => 'INCLUDED'],
            ],
            'obligations' => [],
        ])->assertOk();

        $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $case = FaraidCase::find($caseId);
        $heir = $case->heirs()->where('person_name', 'Ahmad')->first();

        return [$caseId, $heir->id];
    }

    public function test_settlement_module_alone_without_calculator_is_forbidden(): void
    {
        $organization = Organization::factory()->create(['enabled_modules' => ['faraid_settlement']]);
        $user = $this->user($organization);
        $caseId = $this->makeCase($user, $organization);

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/munasakhat", ['origin_entitlement_id' => 1])
            ->assertForbidden();
    }

    public function test_calculator_and_estate_without_settlement_cannot_reach_munasakhat(): void
    {
        $organization = Organization::factory()->create(['enabled_modules' => ['faraid_calculator', 'faraid_estate']]);
        $user = $this->user($organization);
        $caseId = $this->makeCase($user, $organization);

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/munasakhat", ['origin_entitlement_id' => 1])
            ->assertForbidden();
    }

    /**
     * Raw case row for module-gate tests — the org may not have the estate
     * module, so the case is created directly (gate tests never reach the
     * controller).
     */
    private function makeCase(User $user, Organization $organization): int
    {
        return FaraidCase::create([
            'organization_id' => $organization->id,
            'owner_id' => $user->id,
            'case_number' => 'FRD-00001',
            'status' => 'draft',
            'mode' => 'named',
            'deceased_gender' => 'MALE',
            'rule_profile_key' => 'MY_SELANGOR_MAIS_SYAFII_V1',
            'net_estate_status' => 'unresolved',
        ])->id;
    }

    /**
     * docs/adr.md ADR-061 #9 — the happy path. Child is a named draft linked
     * to the parent, deceased_gender derived from the heir's sex, and carries
     * the INHERITED_ENTITLEMENT asset snapped from the parent's latest
     * snapshot.
     */
    public function test_munasakhat_creates_linked_child_with_inherited_asset(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        [$parentId, $heirId] = $this->createLockedNamedParent($user);

        $response = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$parentId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertCreated();

        $response->assertJsonPath('faraid_case.status', 'draft');
        $response->assertJsonPath('faraid_case.mode', 'named');
        $response->assertJsonPath('faraid_case.parent_case_id', $parentId);
        $response->assertJsonPath('faraid_case.origin_entitlement_id', $heirId);
        $response->assertJsonPath('faraid_case.death_sequence', 2);
        // Ahmad is a SON — deceased_gender MALE (HeirType::sex()).
        $response->assertJsonPath('faraid_case.deceased_gender', 'MALE');
        $response->assertJsonPath('faraid_case.net_estate_status', 'unresolved');

        $assets = $response->json('faraid_case.assets');
        $this->assertCount(1, $assets);
        $this->assertSame('INHERITED_ENTITLEMENT', $assets[0]['type']);
        $this->assertSame('Pusaka dari FRD-00001', $assets[0]['description']);

        // docs/adr.md ADR-061 #8 — amount snapped from the parent's latest
        // snapshot at link time. Ahmad's 7/12 of RM495,000 = RM288,750.
        $this->assertSame(28_875_000, $assets[0]['estimated_value_sen']);
        $this->assertSame(1, $assets[0]['ownership_numerator']);
        $this->assertSame(1, $assets[0]['ownership_denominator']);
        $this->assertSame('INCLUDED', $assets[0]['estate_status']);
    }

    /**
     * PRD §33 FT-025 — Munasakhat linkage. The full gold test that closes
     * the golden gate at 25/25. Three properties, all asserted against the
     * real pipeline (not the domain alone):
     *
     * 1. Case A entitlement remains immutable — the parent's snapshot and
     *    per-heir amount are byte-identical after the child is created.
     * 2. X's entitlement becomes an asset of Case B — the child carries an
     *    INHERITED_ENTITLEMENT asset equal to X's frozen share amount.
     * 3. No value is duplicated or lost — the child's inherited asset equals
     *    exactly X's parent amount; the parent still owns that value in its
     *    own snapshot (it is X's frozen entitlement, not a transfer), and a
     *    locked child distributes the full estate it actually received.
     */
    public function test_ft025_munasakhat_linkage(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        [$parentId, $heirId] = $this->createLockedNamedParent($user);

        // Capture Case A's immutable state before linking.
        $parentBefore = FaraidCase::find($parentId)->load('snapshots');
        $parentSnapshotJson = $parentBefore->snapshots()->latest('id')->first()->result_json;

        // The entitlement X (Ahmad) holds in Case A's snapshot.
        $ahmadParentEntitlement = collect($parentSnapshotJson['heirs'])->firstWhere('name', 'Ahmad');
        $this->assertSame('ELIGIBLE', $ahmadParentEntitlement['status']);

        $childResponse = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$parentId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertCreated();
        $childId = $childResponse->json('faraid_case.id');

        // 1. Case A remains immutable — no new snapshot, same JSON.
        $parentAfter = FaraidCase::find($parentId)->load('snapshots');
        $this->assertCount(1, $parentAfter->snapshots);
        $this->assertSame(
            $parentSnapshotJson,
            $parentAfter->snapshots()->latest('id')->first()->result_json,
        );

        // 2. X's entitlement became an asset of Case B — same sen value.
        $inherited = collect($childResponse->json('faraid_case.assets'))->firstWhere('type', 'INHERITED_ENTITLEMENT');
        $this->assertNotNull($inherited);
        $this->assertSame($ahmadParentEntitlement['amount_sen'], $inherited['estimated_value_sen']);
        $this->assertSame(28_875_000, $inherited['estimated_value_sen']);

        // 3. No value duplicated or lost — the child's net estate equals the
        //    inherited value + whatever the deceased X owned separately, and
        //    a full lock distributes exactly that conserved total. Give X one
        //    personal asset, lock the child, and check conservation.
        $this->actingAs($user)->putJson("/api/faraid/cases/{$childId}", [
            'deceased_gender' => 'MALE',
            'named_heirs' => [
                ['type' => 'WIFE', 'name' => 'Aisyah', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
                ['type' => 'SON', 'name' => 'Hakim', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
            ],
            'assets' => [
                ['type' => 'CASH', 'description' => 'Harta Ahmad sendiri', 'estimated_value_sen' => 100_000_00, 'estate_status' => 'INCLUDED'],
            ],
            'obligations' => [],
        ])->assertOk();

        $locked = $this->actingAs($user)->postJson("/api/faraid/cases/{$childId}/lock")->assertCreated();

        // Child net estate = inherited 288,750 + own 100,000 = 388,750.
        $this->assertSame(38_875_000, $locked->json('faraid_case.net_estate_sen'));
        $this->assertSame('final', $locked->json('faraid_case.net_estate_status'));

        // Full conservation on the child's distribution — the inherited value
        // is neither duplicated (parent still holds it in its own frozen
        // snapshot) nor lost (it is fully distributable in the child).
        $heirAmounts = collect($locked->json('result.heirs'))->pluck('amount_sen')->sum();
        $this->assertSame(38_875_000, $heirAmounts + (int) $locked->json('result.residue_amount_sen'));
    }

    /**
     * docs/adr.md ADR-061 #5 — quick-mode parent is rejected.
     */
    public function test_munasakhat_requires_named_mode_parent(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);

        $caseId = $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE']) // quick
            ->assertCreated()
            ->json('faraid_case.id');

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [['type' => 'SON', 'count' => 1]],
        ])->assertOk();
        $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $son = FaraidCase::find($caseId)->heirs()->first();

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/munasakhat", ['origin_entitlement_id' => $son->id])
            ->assertStatus(422);
    }

    /**
     * docs/adr.md ADR-061 #6 — unlocked parent is rejected.
     */
    public function test_munasakhat_requires_locked_parent(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);

        $caseId = $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE', 'mode' => 'named'])
            ->assertCreated()
            ->json('faraid_case.id');

        $heirId = $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'named_heirs' => [
                ['type' => 'SON', 'name' => 'Ahmad', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
            ],
        ])->assertOk()->json('faraid_case.heirs.0.id');

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertStatus(422);
    }

    /**
     * docs/adr.md ADR-061 #6 — a locked parent with unresolved estate facts
     * (net_estate_status !== final) is rejected.
     */
    public function test_munasakhat_requires_final_net_estate(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);

        $caseId = $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE', 'mode' => 'named'])
            ->assertCreated()
            ->json('faraid_case.id');

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'named_heirs' => [
                ['type' => 'SON', 'name' => 'Ahmad', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
            ],
            'assets' => [['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 100_000_00, 'estate_status' => 'PENDING_REVIEW']],
            'obligations' => [],
        ])->assertOk();

        $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated()
            ->assertJsonPath('faraid_case.net_estate_status', 'unresolved');

        $heirId = FaraidCase::find($caseId)->heirs()->first()->id;

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertStatus(422);
    }

    /**
     * docs/adr.md ADR-061 #11 — a non-eligible (disqualified/blocked) heir
     * with zero share cannot become a Munasakhat case.
     */
    public function test_munasakhat_rejects_disqualified_heir(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);

        $caseId = $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE', 'mode' => 'named'])
            ->assertCreated()
            ->json('faraid_case.id');

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'named_heirs' => [
                ['type' => 'SON', 'name' => 'Kafir', 'alive_at_death_status' => 'YES', 'religion_status' => 'NON_MUSLIM', 'lineage_status' => 'CONFIRMED'],
                ['type' => 'SON', 'name' => 'Ahmad', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
            ],
            'assets' => [['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 100_000_00, 'estate_status' => 'INCLUDED']],
            'obligations' => [],
        ])->assertOk();

        $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $kafir = FaraidCase::find($caseId)->heirs()->where('person_name', 'Kafir')->first();

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/munasakhat", ['origin_entitlement_id' => $kafir->id])
            ->assertStatus(422);
    }

    /**
     * docs/adr.md ADR-061 #11 — one entitlement can only spawn one child
     * (unique index + controller guard).
     */
    public function test_munasakhat_rejects_duplicate_origin_entitlement(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        [$parentId, $heirId] = $this->createLockedNamedParent($user);

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$parentId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertCreated();

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$parentId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertStatus(422);
    }

    /**
     * docs/adr.md ADR-061 #10 — unlimited chain: the child of the child
     * carries death_sequence 3 and links to the middle node.
     */
    public function test_munasakhat_chain_extends_beyond_two_cases(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        [$parentId, $heirId] = $this->createLockedNamedParent($user);

        $childId = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$parentId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertCreated()
            ->json('faraid_case.id');

        // Fill the child (Ahmad's own estate) and lock it.
        $this->actingAs($user)->putJson("/api/faraid/cases/{$childId}", [
            'deceased_gender' => 'MALE',
            'named_heirs' => [
                ['type' => 'WIFE', 'name' => 'Aisyah', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
                ['type' => 'SON', 'name' => 'Hakim', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
            ],
            'assets' => [['type' => 'CASH', 'description' => 'Sendiri', 'estimated_value_sen' => 10_000_00, 'estate_status' => 'INCLUDED']],
            'obligations' => [],
        ])->assertOk();

        $this->actingAs($user)->postJson("/api/faraid/cases/{$childId}/lock")->assertCreated();

        // Child is locked and final (its INHERITED_ENTITLEMENT asset is
        // INCLUDED + its own cash asset is INCLUDED) — grandchild is legal.
        $hakim = FaraidCase::find($childId)->heirs()->where('person_name', 'Hakim')->first();

        $grandchild = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$childId}/munasakhat", ['origin_entitlement_id' => $hakim->id])
            ->assertCreated()
            ->json('faraid_case');

        $this->assertSame($childId, $grandchild['parent_case_id']);
        $this->assertSame(3, $grandchild['death_sequence']);
    }

    /**
     * docs/adr.md ADR-061 #13 — INHERITED_ENTITLEMENT is protected: a
     * locked child case's update() rejects any attempt to edit/resubmit it,
     * while allowing the agent to add the deceased's own assets.
     */
    public function test_inherited_entitlement_asset_is_protected_from_update(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        [$parentId, $heirId] = $this->createLockedNamedParent($user);

        $childId = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$parentId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertCreated()
            ->json('faraid_case.id');

        // Try to resubmit (and change) the inherited asset → 422.
        $this->actingAs($user)->putJson("/api/faraid/cases/{$childId}", [
            'deceased_gender' => 'MALE',
            'named_heirs' => [
                ['type' => 'WIFE', 'name' => 'Aisyah', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
            ],
            'assets' => [
                ['type' => 'INHERITED_ENTITLEMENT', 'description' => 'Diubah', 'estimated_value_sen' => 1_00, 'estate_status' => 'INCLUDED'],
            ],
            'obligations' => [],
        ])->assertStatus(422);

        // Adding the deceased's own asset alongside is fine and preserves
        // the inherited asset in the response.
        $response = $this->actingAs($user)->putJson("/api/faraid/cases/{$childId}", [
            'deceased_gender' => 'MALE',
            'named_heirs' => [
                ['type' => 'WIFE', 'name' => 'Aisyah', 'alive_at_death_status' => 'YES', 'religion_status' => 'MUSLIM', 'lineage_status' => 'CONFIRMED'],
            ],
            'assets' => [
                ['type' => 'CASH', 'description' => 'Simpanan Ahmad', 'estimated_value_sen' => 10_000_00, 'estate_status' => 'INCLUDED'],
            ],
            'obligations' => [],
        ])->assertOk();

        $assets = collect($response->json('faraid_case.assets'));
        $inherited = $assets->firstWhere('type', 'INHERITED_ENTITLEMENT');
        $this->assertNotNull($inherited);
        $this->assertSame(28_875_000, $inherited['estimated_value_sen']);
        $this->assertSame(1, $assets->firstWhere('type', 'CASH') !== null ? 1 : 0);
    }

    /**
     * docs/adr.md ADR-061 #12 — a parent with children cannot be deleted.
     */
    public function test_parent_with_child_cannot_be_deleted(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        [$parentId, $heirId] = $this->createLockedNamedParent($user);

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$parentId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertCreated();

        $this->actingAs($user)->deleteJson("/api/faraid/cases/{$parentId}")->assertStatus(422);
    }

    /**
     * docs/adr.md ADR-061 — cross-org isolation: another org's user can't
     * create a Munasakhat on someone else's case.
     */
    public function test_munasakhat_is_owner_scoped_across_orgs(): void
    {
        $orgA = $this->orgWithSettlementEnabled();
        $owner = $this->user($orgA);
        [$parentId, $heirId] = $this->createLockedNamedParent($owner);

        $orgB = Organization::factory()->create(['enabled_modules' => ['faraid_calculator', 'faraid_estate', 'faraid_settlement']]);
        $intruder = $this->user($orgB);

        // Different org — route model binding finds nothing (org scope).
        $this->actingAs($intruder)
            ->postJson("/api/faraid/cases/{$parentId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertNotFound();
    }

    /**
     * docs/adr.md ADR-061 #12/#22 — the show() response exposes the chain and
     * settlements for the UI.
     */
    public function test_show_includes_chain_and_settlement_relations(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        [$parentId, $heirId] = $this->createLockedNamedParent($user);

        $childId = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$parentId}/munasakhat", ['origin_entitlement_id' => $heirId])
            ->assertCreated()
            ->json('faraid_case.id');

        // Parent's show() lists the child in child_cases.
        $parentShow = $this->actingAs($user)->getJson("/api/faraid/cases/{$parentId}")->assertOk();
        $this->assertSame($childId, $parentShow->json('faraid_case.child_cases.0.id'));
        $this->assertSame('FRD-00002', $parentShow->json('faraid_case.child_cases.0.case_number'));

        // Child's show() lists the parent in parent_case.
        $childShow = $this->actingAs($user)->getJson("/api/faraid/cases/{$childId}")->assertOk();
        $this->assertSame($parentId, $childShow->json('faraid_case.parent_case.id'));
        $this->assertSame([], $childShow->json('faraid_case.settlements'));
    }
}
