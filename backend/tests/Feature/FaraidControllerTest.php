<?php

namespace Tests\Feature;

use App\Models\FaraidCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-049, slice 1 (backend persistence + API). Covers the two
 * bars this controller enforces beyond the domain engine itself (already
 * covered by tests/Unit/Faraid): the enabled_modules gate (org opt-in,
 * ADR-049 #1) and the owner-only scoping on every case route.
 */
class FaraidControllerTest extends TestCase
{
    use RefreshDatabase;

    private function orgWithModuleEnabled(): Organization
    {
        return Organization::factory()->create(['enabled_modules' => ['faraid_calculator']]);
    }

    private function user(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    private function wifeSonDaughterPayload(?int $netEstateSen = null): array
    {
        return [
            'deceased_gender' => 'MALE',
            'heirs' => [
                ['type' => 'WIFE', 'count' => 1],
                ['type' => 'SON', 'count' => 1],
                ['type' => 'DAUGHTER', 'count' => 1],
            ],
            'net_estate_sen' => $netEstateSen,
        ];
    }

    public function test_module_not_enabled_returns_403(): void
    {
        $organization = Organization::factory()->create(['enabled_modules' => []]);
        $user = $this->user($organization);

        $this->actingAs($user)
            ->postJson('/api/faraid/calculate', $this->wifeSonDaughterPayload())
            ->assertForbidden();
    }

    public function test_calculate_persists_case_heirs_and_an_immutable_snapshot(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $user = $this->user($organization);

        $response = $this->actingAs($user)
            ->postJson('/api/faraid/calculate', $this->wifeSonDaughterPayload(6_000_000))
            ->assertCreated();

        $response->assertJsonPath('result.status', 'CALCULATED');
        $response->assertJsonPath('case.case_number', 'FRD-00001');
        $response->assertJsonPath('case.status', 'calculated');
        $response->assertJsonPath('case.net_estate_sen', 6_000_000);
        $response->assertJsonCount(3, 'case.heirs');

        // ADR-049 #6 — "papar RM sekali dengan fraction kalau diisi". Wife
        // 1/8 of 6,000,000 sen = 750,000 sen exactly; derived display-only,
        // never fed back into the persisted snapshot's own finalShare.
        $wife = collect($response->json('result.heirs'))->firstWhere('heir_type', 'WIFE');
        $this->assertSame(750_000, $wife['amount_sen']);

        $case = FaraidCase::first();
        $this->assertSame($organization->id, $case->organization_id);
        $this->assertSame($user->id, $case->owner_id);
        $this->assertCount(1, $case->snapshots);

        $snapshot = $case->snapshots->first();
        $this->assertSame('CALCULATED', $snapshot->result_json['status']);
        $this->assertNotEmpty($snapshot->input_hash);
        $this->assertSame($user->id, $snapshot->created_by);
    }

    public function test_calculate_with_input_error_persists_nothing(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $user = $this->user($organization);

        $this->actingAs($user)
            ->postJson('/api/faraid/calculate', [
                'deceased_gender' => 'MALE',
                'heirs' => [['type' => 'HUSBAND', 'count' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'INPUT_ERROR');

        $this->assertSame(0, FaraidCase::count());
    }

    public function test_unsupported_case_still_persists_as_review_required(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $user = $this->user($organization);

        $response = $this->actingAs($user)
            ->postJson('/api/faraid/calculate', [
                'deceased_gender' => 'MALE',
                'heirs' => [['type' => 'FULL_BROTHERS_SON', 'count' => 1]],
            ])
            ->assertCreated();

        $response->assertJsonPath('result.status', 'UNSUPPORTED_CASE');
        $response->assertJsonPath('case.status', 'review_required');
    }

    /**
     * PRD §13/§13.2, ADR-051 — API-level FT-021: a confirmed impediment
     * persists as its own `faraid_case_heirs` row and comes back
     * DISQUALIFIED in blocked_heirs, alongside the plain clean-count row.
     */
    public function test_calculate_with_confirmed_impediment_disqualifies_and_persists(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $user = $this->user($organization);

        $response = $this->actingAs($user)
            ->postJson('/api/faraid/calculate', [
                'deceased_gender' => 'MALE',
                'heirs' => [
                    ['type' => 'SON', 'count' => 1, 'impediment_type' => 'DIFFERENT_RELIGION', 'impediment_determination' => 'CONFIRMED_BY_AUTHORITY'],
                    ['type' => 'SON', 'count' => 1],
                ],
            ])
            ->assertCreated();

        $response->assertJsonPath('result.status', 'CALCULATED');
        $response->assertJsonCount(1, 'result.heirs');
        $response->assertJsonCount(1, 'result.blocked_heirs');
        $response->assertJsonPath('result.blocked_heirs.0.status', 'DISQUALIFIED');
        $response->assertJsonPath('result.heirs.0.final_share.display', '1');

        $response->assertJsonCount(2, 'case.heirs');
        $disqualifiedRow = collect($response->json('case.heirs'))->firstWhere('impediment_type', 'DIFFERENT_RELIGION');
        $this->assertNotNull($disqualifiedRow);
        $this->assertSame('CONFIRMED_BY_AUTHORITY', $disqualifiedRow['impediment_determination']);
    }

    /**
     * PRD §9/§13.1, ADR-051 — API-level FT-022: a disputed impediment stops
     * the whole case at REVIEW_REQUIRED, still persisted (same pattern as
     * every other REVIEW_REQUIRED/UNSUPPORTED_CASE outcome — only
     * INPUT_ERROR skips persistence).
     */
    public function test_calculate_with_disputed_impediment_is_review_required(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $user = $this->user($organization);

        $response = $this->actingAs($user)
            ->postJson('/api/faraid/calculate', [
                'deceased_gender' => 'MALE',
                'heirs' => [
                    ['type' => 'SON', 'count' => 1, 'impediment_type' => 'MURDER', 'impediment_determination' => 'DISPUTED'],
                ],
            ])
            ->assertCreated();

        $response->assertJsonPath('result.status', 'REVIEW_REQUIRED');
        $response->assertJsonPath('case.status', 'review_required');
    }

    public function test_impediment_type_without_determination_is_422(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $user = $this->user($organization);

        $this->actingAs($user)
            ->postJson('/api/faraid/calculate', [
                'deceased_gender' => 'MALE',
                'heirs' => [
                    ['type' => 'SON', 'count' => 1, 'impediment_type' => 'MURDER'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['heirs.0.impediment_determination']);
    }

    /**
     * PRD §31.3, ADR-054 #4 — profile listing is reachable without a case,
     * so the frontend never has to hard-code the active rule version.
     */
    public function test_profiles_endpoint_lists_the_active_profile(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $user = $this->user($organization);

        $response = $this->actingAs($user)->getJson('/api/faraid/profiles')->assertOk();

        $response->assertJsonPath('profiles.0.key', 'MY_SELANGOR_MAIS_SYAFII_V1');
        $response->assertJsonPath('profiles.0.akdariyyah_enabled', false);
    }

    public function test_show_profile_returns_sources_and_unknown_key_is_404(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $user = $this->user($organization);

        $this->actingAs($user)
            ->getJson('/api/faraid/profiles/DOES_NOT_EXIST')
            ->assertNotFound();

        $response = $this->actingAs($user)
            ->getJson('/api/faraid/profiles/MY_SELANGOR_MAIS_SYAFII_V1')
            ->assertOk();

        $response->assertJsonPath('profile.key', 'MY_SELANGOR_MAIS_SYAFII_V1');
        $this->assertIsArray($response->json('profile.sources'));
    }

    public function test_validate_endpoint_does_not_persist(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $user = $this->user($organization);

        $this->actingAs($user)
            ->postJson('/api/faraid/validate', $this->wifeSonDaughterPayload())
            ->assertOk()
            ->assertJsonPath('result.status', 'CALCULATED');

        $this->assertSame(0, FaraidCase::count());
    }

    public function test_case_numbers_increment_per_organization_independently(): void
    {
        $orgA = $this->orgWithModuleEnabled();
        $orgB = $this->orgWithModuleEnabled();
        $userA = $this->user($orgA);
        $userB = $this->user($orgB);

        $this->actingAs($userA)->postJson('/api/faraid/calculate', $this->wifeSonDaughterPayload())->assertCreated();
        $this->actingAs($userA)->postJson('/api/faraid/calculate', $this->wifeSonDaughterPayload())->assertCreated();
        $responseB = $this->actingAs($userB)->postJson('/api/faraid/calculate', $this->wifeSonDaughterPayload())->assertCreated();

        $responseB->assertJsonPath('case.case_number', 'FRD-00001');
    }

    public function test_index_only_returns_the_requesting_users_own_cases(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $owner = $this->user($organization);
        $otherAgent = $this->user($organization);

        $this->actingAs($owner)->postJson('/api/faraid/calculate', $this->wifeSonDaughterPayload())->assertCreated();

        $this->actingAs($otherAgent)
            ->getJson('/api/faraid/cases')
            ->assertOk()
            ->assertJsonCount(0, 'faraid_cases.data');

        $this->actingAs($owner)
            ->getJson('/api/faraid/cases')
            ->assertOk()
            ->assertJsonCount(1, 'faraid_cases.data');
    }

    public function test_show_and_destroy_reject_a_non_owning_user_with_403(): void
    {
        $organization = $this->orgWithModuleEnabled();
        $owner = $this->user($organization);
        $otherAgent = $this->user($organization);

        $caseId = $this->actingAs($owner)
            ->postJson('/api/faraid/calculate', $this->wifeSonDaughterPayload())
            ->json('case.id');

        $this->actingAs($otherAgent)->getJson("/api/faraid/cases/{$caseId}")->assertForbidden();
        $this->actingAs($otherAgent)->deleteJson("/api/faraid/cases/{$caseId}")->assertForbidden();

        $this->actingAs($owner)->getJson("/api/faraid/cases/{$caseId}")->assertOk();
        $this->actingAs($owner)->deleteJson("/api/faraid/cases/{$caseId}")->assertNoContent();
        $this->assertSame(0, FaraidCase::count());
    }

    public function test_case_from_another_organization_is_invisible_even_to_a_valid_faraid_user(): void
    {
        $orgA = $this->orgWithModuleEnabled();
        $orgB = $this->orgWithModuleEnabled();
        $userA = $this->user($orgA);
        $userB = $this->user($orgB);

        $caseId = $this->actingAs($userA)
            ->postJson('/api/faraid/calculate', $this->wifeSonDaughterPayload())
            ->json('case.id');

        $this->actingAs($userB)->getJson("/api/faraid/cases/{$caseId}")->assertNotFound();
    }

    /**
     * docs/adr.md ADR-057 #3 — the rule-explanation register endpoint is
     * platform-level: reachable WITHOUT the faraid_calculator module (an org
     * without the module must still be able to explain rules it sees in old
     * results/snapshots), and it returns the full static register keyed for
     * lookup by rule_id.
     */
    public function test_rule_explanation_register_is_available_without_the_module_gate(): void
    {
        $organization = Organization::factory()->create(['enabled_modules' => []]);
        $user = $this->user($organization);

        $response = $this->actingAs($user)
            ->getJson('/api/faraid/rules')
            ->assertOk();

        // Symfony's Cache-Control is a structured HeaderBag value that
        // normalizes ordering (e.g. "max-age=3600, public") — assert the
        // two directives are present rather than the exact string order.
        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('max-age=3600', $cacheControl);

        $rules = collect($response->json('rules'));
        $this->assertGreaterThanOrEqual(56, $rules->count());

        $husbandNormal = $rules->firstWhere('rule_id', 'FARD-HUSBAND-NORMAL-001');
        $this->assertNotNull($husbandNormal);
        $this->assertSame('Suami — 1/2', $husbandNormal['name']);
        $this->assertNotSame('', $husbandNormal['explanation']);
        $this->assertNotEmpty($husbandNormal['source_ids']);

        $akdariyyah = $rules->firstWhere('rule_id', 'SPECIAL-AKDARIYYAH-HUSBAND-001');
        $this->assertNotNull($akdariyyah);
        $this->assertContains('SRC-UM-ZAYD-SPECIAL-CASES', $akdariyyah['source_ids']);

        $impediment = $rules->firstWhere('rule_id', 'IMPEDIMENT-DIFFERENT_RELIGION-DISQUALIFIED-001');
        $this->assertNotNull($impediment);
        $this->assertContains('SRC-MAIS-HALANGAN', $impediment['source_ids']);
    }

    public function test_rule_explanation_register_requires_authentication(): void
    {
        $this->getJson('/api/faraid/rules')->assertUnauthorized();
    }
}
