<?php

namespace Tests\Feature;

use App\Models\FaraidCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-061 — Release 2 Takharuj settlement workflow (PRD-faraid.md
 * §21). Covers the 4-state lifecycle (#16), the two compensation forms with
 * their distinct conservation invariants (#18), partial/full withdrawal
 * (#19), the estate-funded all-consent gate (#20), multiple settlements per
 * snapshot / re-lock snapshot freezing (#21), and the delete-blocked rules
 * (#22).
 */
class FaraidSettlementControllerTest extends TestCase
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
     * Named parent: deceased MALE, wife Siti (1/8), son Ahmad (7/12),
     * daughter Fatimah (7/24) — RM495,000 net. Returns the locked case id.
     */
    private function createLockedFinalCase(User $user): int
    {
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

        return $caseId;
    }

    public function test_settlement_requires_locked_final_case(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);

        $caseId = $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE', 'mode' => 'named'])
            ->assertCreated()
            ->json('faraid_case.id');

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Ahmad' => '1/1'],
            ])
            ->assertStatus(422);
    }

    /**
     * docs/adr.md ADR-061 #14/#16/#18a — create computes the settlement in
     * DRAFT, external compensation conserves the estate ledger exactly.
     */
    public function test_store_computes_external_compensation_draft(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        $caseId = $this->createLockedFinalCase($user);

        $response = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Ahmad' => '1/1'],
                'compensation' => ['Ahmad' => 5_000_00],
            ])
            ->assertCreated();

        $response->assertJsonPath('settlement.type', 'TAKHARUJ');
        $response->assertJsonPath('settlement.status', 'DRAFT');
        $response->assertJsonPath('settlement.settlement_number', 'STL-00001');
        $response->assertJsonPath('settlement.result.is_conserved', true);
        $response->assertJsonPath('settlement.result.net_estate_sen', 495_000_00);

        // Ahmad (7/12 of 495,000 = 288,750) fully withdraws; released share
        // split equally between Siti + Fatimah. External compensation does NOT
        // touch the estate ledger — sum(final) must still be RM495,000.
        $final = $response->json('settlement.result.final_amount_sen');
        $this->assertSame(495_000_00, array_sum($final));
        $this->assertSame(0, $final['Ahmad']);

        // Siti original 61,875 + (288,750 / 2) = 206,250;
        // Fatimah original 144,375 + (288,750 / 2) = 288,750.
        $this->assertSame(206_250_00, $final['Siti']);
        $this->assertSame(288_750_00, $final['Fatimah']);

        $this->assertSame(['sum(final) === net_estate_sen'], [$response->json('settlement.result.invariant_message')]);
    }

    /**
     * docs/adr.md ADR-061 #18b — estate-funded compensation shrinks the
     * estate: sum(final) === net_estate − compensation.
     */
    public function test_store_estate_funded_compensation_shrinks_estate(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        $caseId = $this->createLockedFinalCase($user);

        $response = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'ESTATE',
                'withdrawals' => ['Ahmad' => '1/1'],
                'compensation' => ['Ahmad' => 28_875_000], // exactly Ahmad's share
            ])
            ->assertCreated();

        // Estate shrinks by the full compensation: sum(final) = 495,000 − 288,750.
        $final = $response->json('settlement.result.final_amount_sen');
        $this->assertSame(206_250_00, array_sum($final));
        $this->assertSame(0, $final['Ahmad']);
        $this->assertTrue($response->json('settlement.result.is_conserved'));
    }

    /**
     * docs/adr.md ADR-061 #17 — method is recorded with its sources; source
     * register entries exist for the two new Mufti Selangor citations.
     */
    public function test_store_records_method_and_source_ids(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        $caseId = $this->createLockedFinalCase($user);

        $response = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'PROPORTIONAL_RENORMALIZE',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Ahmad' => '1/1'],
            ])
            ->assertCreated();

        $this->assertSame('PROPORTIONAL_RENORMALIZE', $response->json('settlement.method.value'));
        $this->assertContains('SRC-MAIS-TAKHARUJ', $response->json('settlement.method.source_ids'));
        $this->assertContains('SRC-MUFTSEL-TAKHARUJ', $response->json('settlement.method.source_ids'));
    }

    /**
     * docs/adr.md ADR-061 #19 — partial withdrawal releases a fraction only.
     */
    public function test_partial_withdrawal(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        $caseId = $this->createLockedFinalCase($user);

        $response = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Ahmad' => '1/2'],
            ])
            ->assertCreated();

        $final = $response->json('settlement.result.final_amount_sen');
        // Ahmad keeps half of 288,750 = 144,375; releases the other 144,375
        // split equally to Siti + Fatimah (72,187.5 each).
        $this->assertSame(495_000_00, array_sum($final));
        $this->assertSame(144_375_00, $final['Ahmad']);
        $this->assertGreaterThan(61_875_00, $final['Siti']);
        $this->assertGreaterThan(144_375_00, $final['Fatimah']);
    }

    /**
     * docs/adr.md ADR-061 #16/#20 — full lifecycle to AGREED requires every
     * eligible heir's consent (estate-funded form).
     */
    public function test_full_lifecycle_to_agreed_requires_all_consent(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        $caseId = $this->createLockedFinalCase($user);

        $settlementId = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'ESTATE',
                'withdrawals' => ['Ahmad' => '1/1'],
                'compensation' => ['Ahmad' => 10_000_00],
            ])
            ->assertCreated()
            ->json('settlement.id');

        // DRAFT → CONSENT_PENDING with only some consent → legal.
        $pending = $this->actingAs($user)
            ->patchJson("/api/faraid/settlements/{$settlementId}/status", [
                'status' => 'CONSENT_PENDING',
                'consent_records' => [
                    ['name' => 'Siti', 'role' => 'WIFE', 'consented' => true],
                    ['name' => 'Ahmad', 'role' => 'SON', 'consented' => true],
                ],
            ])
            ->assertOk();

        $this->assertSame('CONSENT_PENDING', $pending->json('settlement.status'));

        // Attempt AGREED with missing Fatimah consent → 422, stays pending.
        $this->actingAs($user)
            ->patchJson("/api/faraid/settlements/{$settlementId}/status", ['status' => 'AGREED'])
            ->assertStatus(422);

        // Now consent all three → AGREED.
        $agreed = $this->actingAs($user)
            ->patchJson("/api/faraid/settlements/{$settlementId}/status", [
                'status' => 'AGREED',
                'consent_records' => [
                    ['name' => 'Siti', 'role' => 'WIFE', 'consented' => true],
                    ['name' => 'Ahmad', 'role' => 'SON', 'consented' => true],
                    ['name' => 'Fatimah', 'role' => 'DAUGHTER', 'consented' => true],
                ],
            ])
            ->assertOk();

        $this->assertSame('AGREED', $agreed->json('settlement.status'));
        $this->assertCount(3, $agreed->json('settlement.consent_records'));

        // AGREED is terminal — no more transitions, no edits, no delete.
        $this->actingAs($user)
            ->patchJson("/api/faraid/settlements/{$settlementId}/status", ['status' => 'CANCELLED'])
            ->assertStatus(422);

        $this->actingAs($user)
            ->putJson("/api/faraid/settlements/{$settlementId}", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Siti' => '1/1'],
            ])
            ->assertStatus(422);

        $this->actingAs($user)
            ->deleteJson("/api/faraid/settlements/{$settlementId}")
            ->assertStatus(422);

        // Case itself can no longer be deleted either (ADR-061 #22).
        $this->actingAs($user)->deleteJson("/api/faraid/cases/{$caseId}")->assertStatus(422);
    }

    public function test_cancel_is_legal_from_draft_and_consent_pending(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        $caseId = $this->createLockedFinalCase($user);

        $draftId = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Ahmad' => '1/1'],
            ])
            ->assertCreated()
            ->json('settlement.id');

        $this->actingAs($user)
            ->patchJson("/api/faraid/settlements/{$draftId}/status", ['status' => 'CANCELLED'])
            ->assertOk()
            ->assertJsonPath('settlement.status', 'CANCELLED');

        // A cancelled settlement is kept (history) — cannot delete.
        $this->actingAs($user)->deleteJson("/api/faraid/settlements/{$draftId}")->assertStatus(422);
    }

    /**
     * docs/adr.md ADR-061 #21 — multiple settlements per case; a re-lock
     * keys a NEW settlement to the new snapshot while old ones stay on theirs.
     */
    public function test_relock_keys_new_settlement_to_new_snapshot(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        $caseId = $this->createLockedFinalCase($user);

        $first = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Ahmad' => '1/1'],
            ])
            ->assertCreated()
            ->json('settlement');

        // Financial fact change + re-lock → new snapshot.
        $case = FaraidCase::find($caseId);
        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'named_heirs' => $case->heirs()->get()->map(fn ($h) => [
                'type' => $h->heir_type,
                'name' => $h->person_name,
                'alive_at_death_status' => $h->alive_at_death_status,
                'religion_status' => $h->religion_status,
                'lineage_status' => $h->lineage_status,
            ])->values()->all(),
            'assets' => [
                ['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 600_000_00, 'estate_status' => 'INCLUDED'],
            ],
            'obligations' => [],
        ])->assertOk();

        $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $second = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Ahmad' => '1/1'],
            ])
            ->assertCreated()
            ->json('settlement');

        $this->assertNotSame($first['snapshot_id'], $second['snapshot_id']);
        $this->assertSame($first['case_id'], $second['case_id']);

        // The first settlement still points at its own snapshot (unchanged).
        $this->assertSame(495_000_00, $this->actingAs($user)->getJson("/api/faraid/settlements/{$first['id']}")->json('settlement.result.net_estate_sen'));
        $this->assertSame(600_000_00, $second['result']['net_estate_sen']);
    }

    public function test_withdrawal_name_must_be_eligible_heir(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        $caseId = $this->createLockedFinalCase($user);

        $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['OrangAsing' => '1/1'],
            ])
            ->assertStatus(422);
    }

    public function test_cross_org_settlement_is_not_found(): void
    {
        $orgA = $this->orgWithSettlementEnabled();
        $owner = $this->user($orgA);
        $caseId = $this->createLockedFinalCase($owner);

        $settlementId = $this->actingAs($owner)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Ahmad' => '1/1'],
            ])
            ->assertCreated()
            ->json('settlement.id');

        $orgB = Organization::factory()->create(['enabled_modules' => ['faraid_calculator', 'faraid_estate', 'faraid_settlement']]);
        $intruder = $this->user($orgB);

        // Settlement belongs to org A — route binding (org scope) 404s in org B.
        $this->actingAs($intruder)->getJson("/api/faraid/settlements/{$settlementId}")->assertNotFound();

        // Same org, different owner → 403 (owner bar, not org bar).
        $sameOrgOther = $this->user($orgA);
        $this->actingAs($sameOrgOther)->getJson("/api/faraid/settlements/{$settlementId}")->assertForbidden();
    }

    public function test_update_only_allowed_in_draft(): void
    {
        $organization = $this->orgWithSettlementEnabled();
        $user = $this->user($organization);
        $caseId = $this->createLockedFinalCase($user);

        $settlementId = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/settlements", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Ahmad' => '1/1'],
            ])
            ->assertCreated()
            ->json('settlement.id');

        $this->actingAs($user)
            ->patchJson("/api/faraid/settlements/{$settlementId}/status", ['status' => 'CONSENT_PENDING'])
            ->assertOk();

        // Past the edit point.
        $this->actingAs($user)
            ->putJson("/api/faraid/settlements/{$settlementId}", [
                'method' => 'EQUAL_SPLIT',
                'compensation_source' => 'EXTERNAL',
                'withdrawals' => ['Siti' => '1/1'],
            ])
            ->assertStatus(422);
    }
}
