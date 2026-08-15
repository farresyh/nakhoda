<?php

namespace Tests\Feature;

use App\Models\FaraidCase;
use App\Models\Organization;
use App\Models\User;
use App\Services\FaraidNetEstateCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-050 #4, PRD-faraid.md FT-023 (estate arithmetic).
 */
class FaraidNetEstateCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private function makeCase(Organization $organization, User $owner, array $overrides = []): FaraidCase
    {
        return FaraidCase::create(array_merge([
            'organization_id' => $organization->id,
            'owner_id' => $owner->id,
            'case_number' => 'FRD-TEST-'.uniqid(),
            'status' => 'draft',
            'deceased_gender' => 'MALE',
        ], $overrides));
    }

    public function test_ft023_estate_arithmetic(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        $case = $this->makeCase($organization, $owner, [
            'harta_sepencarian_claim_status' => 'CONFIRMED',
            'harta_sepencarian_confirmed_amount_sen' => 100_000 * 100,
            'wasiat_validation_status' => 'VALIDATED',
            'wasiat_amount_sen' => 30_000 * 100,
        ]);

        $case->assets()->create([
            'type' => 'PROPERTY', 'description' => 'Rumah', 'estimated_value_sen' => 500_000 * 100,
            'estate_status' => 'INCLUDED',
        ]);
        $case->obligations()->create(['type' => 'FUNERAL', 'amount_sen' => 5_000 * 100, 'status' => 'CONFIRMED']);
        $case->obligations()->create(['type' => 'BANK', 'amount_sen' => 45_000 * 100, 'status' => 'CONFIRMED']);

        $result = (new FaraidNetEstateCalculator)->calculate($case->fresh(['assets', 'obligations']));

        $this->assertTrue($result['is_final']);
        $this->assertSame(320_000 * 100, $result['net_estate_sen']);
    }

    public function test_pending_asset_makes_the_case_unresolved(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $case = $this->makeCase($organization, $owner);

        $case->assets()->create([
            'type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 10_000 * 100,
            'estate_status' => 'PENDING_REVIEW',
        ]);

        $result = (new FaraidNetEstateCalculator)->calculate($case->fresh(['assets', 'obligations']));

        $this->assertFalse($result['is_final']);
        $this->assertNull($result['net_estate_sen']);
    }

    public function test_disputed_obligation_makes_the_case_unresolved(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $case = $this->makeCase($organization, $owner);

        $case->assets()->create(['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 10_000 * 100, 'estate_status' => 'INCLUDED']);
        $case->obligations()->create(['type' => 'BANK', 'amount_sen' => 1_000 * 100, 'status' => 'DISPUTED']);

        $result = (new FaraidNetEstateCalculator)->calculate($case->fresh(['assets', 'obligations']));

        $this->assertFalse($result['is_final']);
        $this->assertNull($result['net_estate_sen']);
    }

    public function test_excluded_and_pending_wasiat_are_excluded_but_do_not_block_resolution(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $case = $this->makeCase($organization, $owner, ['wasiat_validation_status' => 'NONE']);

        $case->assets()->create(['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 10_000 * 100, 'estate_status' => 'INCLUDED']);
        $case->assets()->create(['type' => 'PROPERTY', 'description' => 'Bukan milik si mati', 'estimated_value_sen' => 999_999 * 100, 'estate_status' => 'EXCLUDED']);

        $result = (new FaraidNetEstateCalculator)->calculate($case->fresh(['assets', 'obligations']));

        $this->assertTrue($result['is_final']);
        $this->assertSame(10_000 * 100, $result['net_estate_sen']);
    }

    public function test_ownership_fraction_reduces_asset_contribution(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $case = $this->makeCase($organization, $owner);

        // Deceased only owned half the property.
        $case->assets()->create([
            'type' => 'PROPERTY', 'description' => 'Rumah kongsi', 'estimated_value_sen' => 200_000 * 100,
            'estate_status' => 'INCLUDED', 'ownership_numerator' => 1, 'ownership_denominator' => 2,
        ]);

        $result = (new FaraidNetEstateCalculator)->calculate($case->fresh(['assets', 'obligations']));

        $this->assertTrue($result['is_final']);
        $this->assertSame(100_000 * 100, $result['net_estate_sen']);
    }

    public function test_insolvent_estate_clamps_to_zero_not_negative(): void
    {
        $organization = Organization::factory()->create();
        $owner = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $case = $this->makeCase($organization, $owner);

        $case->assets()->create(['type' => 'CASH', 'description' => 'Simpanan', 'estimated_value_sen' => 1_000 * 100, 'estate_status' => 'INCLUDED']);
        $case->obligations()->create(['type' => 'BANK', 'amount_sen' => 5_000 * 100, 'status' => 'CONFIRMED']);

        $result = (new FaraidNetEstateCalculator)->calculate($case->fresh(['assets', 'obligations']));

        $this->assertTrue($result['is_final']);
        $this->assertSame(0, $result['net_estate_sen']);
    }
}
