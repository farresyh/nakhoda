<?php

namespace Tests\Feature;

use App\Models\FaraidCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-050 — Faraid Calculator Release 1B (estate workflow).
 * Covers the draft-then-lock lifecycle: store() creates a draft, update()
 * freely edits pre-lock and financial-facts-only post-lock, lock() runs the
 * engine + FaraidNetEstateCalculator + MoneyAllocator and persists a
 * snapshot.
 */
class FaraidEstateControllerTest extends TestCase
{
    use RefreshDatabase;

    private function orgWithEstateEnabled(): Organization
    {
        return Organization::factory()->create(['enabled_modules' => ['faraid_calculator', 'faraid_estate']]);
    }

    private function user(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    public function test_faraid_estate_alone_without_faraid_calculator_is_still_forbidden(): void
    {
        // Outer module:faraid_calculator gate wraps the whole /faraid/*
        // group (routes/api.php) — faraid_estate alone can never reach it.
        $organization = Organization::factory()->create(['enabled_modules' => ['faraid_estate']]);
        $user = $this->user($organization);

        $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE'])
            ->assertForbidden();
    }

    public function test_faraid_calculator_alone_without_faraid_estate_cannot_reach_1b_endpoints(): void
    {
        $organization = Organization::factory()->create(['enabled_modules' => ['faraid_calculator']]);
        $user = $this->user($organization);

        $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE'])
            ->assertForbidden();
    }

    public function test_store_creates_an_empty_draft_case(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $user = $this->user($organization);

        $response = $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE'])
            ->assertCreated();

        $response->assertJsonPath('faraid_case.status', 'draft');
        $response->assertJsonPath('faraid_case.net_estate_status', 'unresolved');
        $response->assertJsonPath('faraid_case.case_number', 'FRD-00001');
    }

    private function createDraftCase(User $user): int
    {
        return $this->actingAs($user)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE'])
            ->json('faraid_case.id');
    }

    public function test_update_before_lock_replaces_heirs_assets_and_obligations_freely(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $user = $this->user($organization);
        $caseId = $this->createDraftCase($user);

        $response = $this->actingAs($user)
            ->putJson("/api/faraid/cases/{$caseId}", [
                'deceased_gender' => 'MALE',
                'heirs' => [
                    ['type' => 'WIFE', 'count' => 1],
                    ['type' => 'SON', 'count' => 1],
                    ['type' => 'DAUGHTER', 'count' => 1],
                ],
                'assets' => [
                    ['type' => 'PROPERTY', 'description' => 'Rumah', 'estimated_value_sen' => 500_000_00, 'estate_status' => 'INCLUDED'],
                ],
                'obligations' => [
                    ['type' => 'FUNERAL', 'amount_sen' => 5_000_00, 'status' => 'CONFIRMED'],
                    ['type' => 'BANK', 'amount_sen' => 45_000_00, 'status' => 'CONFIRMED'],
                ],
                'harta_sepencarian_claim_status' => 'CONFIRMED',
                'harta_sepencarian_confirmed_amount_sen' => 100_000_00,
                'wasiat_validation_status' => 'VALIDATED',
                'wasiat_amount_sen' => 30_000_00,
            ])
            ->assertOk();

        $response->assertJsonCount(3, 'faraid_case.heirs');
        $response->assertJsonCount(1, 'faraid_case.assets');
        $response->assertJsonCount(2, 'faraid_case.obligations');

        // Re-submitting with a different heir set before lock is fine —
        // still a draft, full replace.
        $this->actingAs($user)
            ->putJson("/api/faraid/cases/{$caseId}", [
                'deceased_gender' => 'MALE',
                'heirs' => [['type' => 'SON', 'count' => 2]],
                'assets' => [],
                'obligations' => [],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'faraid_case.heirs');
    }

    public function test_lock_ft023_estate_arithmetic_and_conserved_amounts(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $user = $this->user($organization);
        $caseId = $this->createDraftCase($user);

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [
                ['type' => 'WIFE', 'count' => 1],
                ['type' => 'SON', 'count' => 1],
                ['type' => 'DAUGHTER', 'count' => 1],
            ],
            'assets' => [
                ['type' => 'PROPERTY', 'description' => 'Rumah', 'estimated_value_sen' => 500_000_00, 'estate_status' => 'INCLUDED'],
            ],
            'obligations' => [
                ['type' => 'FUNERAL', 'amount_sen' => 5_000_00, 'status' => 'CONFIRMED'],
                ['type' => 'BANK', 'amount_sen' => 45_000_00, 'status' => 'CONFIRMED'],
            ],
            'harta_sepencarian_claim_status' => 'CONFIRMED',
            'harta_sepencarian_confirmed_amount_sen' => 100_000_00,
            'wasiat_validation_status' => 'VALIDATED',
            'wasiat_amount_sen' => 30_000_00,
        ])->assertOk();

        $response = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/lock")
            ->assertCreated();

        $response->assertJsonPath('faraid_case.status', 'calculated');
        $response->assertJsonPath('faraid_case.net_estate_status', 'final');
        $response->assertJsonPath('faraid_case.net_estate_sen', 320_000_00);
        $response->assertJsonPath('result.net_estate_sen', 320_000_00);

        // wife 1/8, son 7/12, daughter 7/24 of RM320,000 = 32,000,000 sen.
        // Wife divides exactly (4,000,000). Son floors to 18,666,666
        // (remainder 8/12 = 2/3) and daughter floors to 9,333,333
        // (remainder 8/24 = 1/3) — sum of floors is 1 sen short, and son's
        // larger remainder (2/3 > 1/3) wins it under MoneyAllocator's
        // largest-remainder method.
        $heirs = collect($response->json('result.heirs'))->keyBy('heir_type');
        $this->assertSame(4_000_000, $heirs['WIFE']['amount_sen']);
        $this->assertSame(18_666_667, $heirs['SON']['amount_sen']);
        $this->assertSame(9_333_333, $heirs['DAUGHTER']['amount_sen']);

        $this->assertSame(32_000_000, $heirs->sum('amount_sen'));

        $case = FaraidCase::find($caseId);
        $this->assertCount(1, $case->snapshots);
    }

    /**
     * PRD §33 FT-024 — cent conservation. `MoneyAllocator`'s largest-
     * remainder logic is already exercised at the unit level
     * (MoneyAllocatorTest), but FT-024 itself is a full-pipeline golden
     * test: an estate that doesn't divide evenly among a real engine
     * result's shares, asserted through the actual lock() flow (only lock()
     * calls MoneyAllocator — 1A's calculate() still uses floor-only display
     * amounts, ADR-049 #6, no conservation guarantee there by design).
     *
     * Musytarikah pattern (FT-008): husband 1/2, mother 1/6, 2 maternal
     * sisters + 1 full brother share 1/3 of the pool equally — collectively
     * 2/9 for the sisters (one combined heir row) and 1/9 for the brother.
     * RM1,000.00 does not divide evenly by 6 or 9.
     */
    public function test_ft024_cent_conservation(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $user = $this->user($organization);
        $caseId = $this->createDraftCase($user);

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'FEMALE',
            'heirs' => [
                ['type' => 'HUSBAND', 'count' => 1],
                ['type' => 'MOTHER', 'count' => 1],
                ['type' => 'MATERNAL_SISTER', 'count' => 2],
                ['type' => 'FULL_BROTHER', 'count' => 1],
            ],
            'assets' => [
                ['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 100_000, 'estate_status' => 'INCLUDED'],
            ],
            'obligations' => [],
        ])->assertOk();

        $response = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/lock")
            ->assertCreated();

        $response->assertJsonPath('faraid_case.net_estate_status', 'final');
        $response->assertJsonPath('result.net_estate_sen', 100_000);
        $response->assertJsonPath('result.case_flags.0', 'MUSYTARIKAH');

        // Floors: husband 50,000 (exact), mother 16,666 (rem 2/3), sisters
        // 22,222 (rem 2/9), brother 11,111 (rem 1/9) — 99,999 total, 1 sen
        // short. Mother's remainder (2/3) is the largest, so she gets it.
        $heirs = collect($response->json('result.heirs'))->keyBy('heir_type');
        $this->assertSame(50_000, $heirs['HUSBAND']['amount_sen']);
        $this->assertSame(16_667, $heirs['MOTHER']['amount_sen']);
        $this->assertSame(22_222, $heirs['MATERNAL_SISTER']['amount_sen']);
        $this->assertSame(11_111, $heirs['FULL_BROTHER']['amount_sen']);

        $this->assertSame(100_000, $heirs->sum('amount_sen'));
    }

    public function test_lock_with_pending_obligation_computes_fraction_but_withholds_money(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $user = $this->user($organization);
        $caseId = $this->createDraftCase($user);

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [['type' => 'WIFE', 'count' => 1], ['type' => 'SON', 'count' => 1]],
            'assets' => [['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 100_000_00, 'estate_status' => 'INCLUDED']],
            'obligations' => [['type' => 'BANK', 'amount_sen' => 10_000_00, 'status' => 'PENDING']],
        ])->assertOk();

        $response = $this->actingAs($user)
            ->postJson("/api/faraid/cases/{$caseId}/lock")
            ->assertCreated();

        $response->assertJsonPath('faraid_case.status', 'calculated');
        $response->assertJsonPath('faraid_case.net_estate_status', 'unresolved');
        $response->assertJsonPath('faraid_case.net_estate_sen', null);
        $response->assertJsonPath('result.net_estate_sen', null);

        $wife = collect($response->json('result.heirs'))->firstWhere('heir_type', 'WIFE');
        $this->assertSame('1/8', $wife['final_share']['display']);
        $this->assertNull($wife['amount_sen']);
    }

    public function test_relock_after_resolving_a_pending_obligation_creates_a_second_snapshot(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $user = $this->user($organization);
        $caseId = $this->createDraftCase($user);

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [['type' => 'SON', 'count' => 1]],
            'assets' => [['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 100_000_00, 'estate_status' => 'INCLUDED']],
            'obligations' => [['type' => 'BANK', 'amount_sen' => 10_000_00, 'status' => 'PENDING']],
        ])->assertOk();

        $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated()
            ->assertJsonPath('faraid_case.net_estate_status', 'unresolved');

        // Debt resolves — same case, heirs untouched, obligation flips to
        // CONFIRMED.
        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [['type' => 'SON', 'count' => 1]],
            'assets' => [['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 100_000_00, 'estate_status' => 'INCLUDED']],
            'obligations' => [['type' => 'BANK', 'amount_sen' => 10_000_00, 'status' => 'CONFIRMED']],
        ])->assertOk();

        $response = $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $response->assertJsonPath('faraid_case.net_estate_status', 'final');
        $response->assertJsonPath('faraid_case.net_estate_sen', 90_000_00);

        $case = FaraidCase::find($caseId);
        $this->assertCount(2, $case->snapshots);
    }

    public function test_update_after_lock_rejects_a_heir_composition_change(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $user = $this->user($organization);
        $caseId = $this->createDraftCase($user);

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [['type' => 'SON', 'count' => 1]],
        ])->assertOk();
        $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [['type' => 'SON', 'count' => 2]],
        ])->assertStatus(422);

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'FEMALE',
            'heirs' => [['type' => 'SON', 'count' => 1]],
        ])->assertStatus(422);
    }

    /**
     * PRD §13, ADR-051 — draft-then-lock's heir-freeze (ADR-050 #8) covers an
     * impediment declaration too, not just type/count.
     */
    public function test_lock_with_confirmed_impediment_disqualifies_and_freezes_it(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $user = $this->user($organization);
        $caseId = $this->createDraftCase($user);

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [
                ['type' => 'SON', 'count' => 1, 'impediment_type' => 'DIFFERENT_RELIGION', 'impediment_determination' => 'CONFIRMED_BY_AUTHORITY'],
                ['type' => 'SON', 'count' => 1],
            ],
        ])->assertOk();

        $response = $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $response->assertJsonPath('result.status', 'CALCULATED');
        $response->assertJsonCount(1, 'result.blocked_heirs');
        $response->assertJsonPath('result.blocked_heirs.0.status', 'DISQUALIFIED');

        // Frozen after lock — dropping the impediment on the same heir type/count is rejected.
        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [
                ['type' => 'SON', 'count' => 1],
                ['type' => 'SON', 'count' => 1],
            ],
        ])->assertStatus(422);
    }

    public function test_update_after_lock_still_allows_financial_fact_changes(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $user = $this->user($organization);
        $caseId = $this->createDraftCase($user);

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [['type' => 'SON', 'count' => 1]],
        ])->assertOk();
        $this->actingAs($user)->postJson("/api/faraid/cases/{$caseId}/lock")->assertCreated();

        $this->actingAs($user)->putJson("/api/faraid/cases/{$caseId}", [
            'deceased_gender' => 'MALE',
            'heirs' => [['type' => 'SON', 'count' => 1]],
            'assets' => [['type' => 'CASH', 'description' => 'Simpanan baharu', 'estimated_value_sen' => 5_000_00, 'estate_status' => 'INCLUDED']],
        ])
            ->assertOk()
            ->assertJsonCount(1, 'faraid_case.assets');
    }

    public function test_other_org_member_gets_403_on_update_and_lock(): void
    {
        $organization = $this->orgWithEstateEnabled();
        $owner = $this->user($organization);
        $otherAgent = $this->user($organization);
        $caseId = $this->createDraftCase($owner);

        $this->actingAs($otherAgent)
            ->putJson("/api/faraid/cases/{$caseId}", ['deceased_gender' => 'MALE', 'heirs' => []])
            ->assertForbidden();

        $this->actingAs($otherAgent)
            ->postJson("/api/faraid/cases/{$caseId}/lock")
            ->assertForbidden();
    }
}
