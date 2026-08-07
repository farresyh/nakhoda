<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 0 (docs/adr.md ADR-032, build order) — the 5 new organizations
 * columns and their Tier 1 defaults (ADR-029 #12). The demo-insurance
 * tier=custom backfill this migration also performs is a one-time data
 * fix with no row to act on in the test database (RefreshDatabase only
 * runs migrations, never DatabaseSeeder) — verified separately against
 * the real dev Postgres instead, same pattern every other phase's schema
 * slice has followed.
 */
class UsageMeteringSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_organization_gets_tier_1_defaults(): void
    {
        $organization = Organization::factory()->create()->fresh();

        $this->assertSame('1', $organization->tier);
        $this->assertSame(5, $organization->agent_limit);
        $this->assertSame(300, $organization->monthly_message_quota);
        $this->assertSame(10, $organization->monthly_roleplay_quota);
        $this->assertSame(40, $organization->per_agent_fair_use_pct);
    }

    public function test_usage_metering_columns_are_mass_assignable(): void
    {
        $organization = Organization::create([
            'name' => 'Custom Deal Co',
            'code' => 'custom-deal-co',
            'vertical' => 'insurance',
            'display_name' => 'Custom Deal Co',
            'status' => 'active',
            'tier' => 'custom',
            'agent_limit' => 99999,
            'monthly_message_quota' => 99999,
            'monthly_roleplay_quota' => 99999,
            'per_agent_fair_use_pct' => 50,
        ]);

        $organization->refresh();

        $this->assertSame('custom', $organization->tier);
        $this->assertSame(99999, $organization->agent_limit);
        $this->assertSame(99999, $organization->monthly_message_quota);
        $this->assertSame(99999, $organization->monthly_roleplay_quota);
        $this->assertSame(50, $organization->per_agent_fair_use_pct);
    }
}
