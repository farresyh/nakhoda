<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\UsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * docs/adr.md ADR-044 build order #3 — org creation with a trial, tier
 * auto-fill, `custom` as "Unlimited" (null quota columns), and the
 * platform:expire-trials auto-suspend command.
 */
class PlatformTrialAndTierTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'organization_id' => null,
            'role' => 'platform_admin',
            'status' => 'active',
        ]);
    }

    public function test_creating_an_organization_starts_a_trial_on_tier_2_numbers(): void
    {
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->postJson('/api/platform/organizations', [
            'name' => 'JW Agency',
            'code' => 'jw-agency',
            'leader_name' => 'JW Leader',
            'leader_email' => 'leader@jw.test',
            'trial_duration_days' => 14,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('organization.tier', '2');
        $response->assertJsonPath('organization.subscription_status', 'trial');
        $response->assertJsonPath('organization.status', 'active');
        $this->assertNotEmpty($response->json('temporary_password'));

        $organization = Organization::where('code', 'jw-agency')->firstOrFail();
        $this->assertSame(10, $organization->agent_limit);
        $this->assertSame(400, $organization->monthly_message_quota);
        $this->assertSame(13, $organization->monthly_roleplay_quota);
        $this->assertTrue($organization->trial_ends_at->isSameDay(now()->addDays(14)));

        $this->assertDatabaseHas('users', [
            'email' => 'leader@jw.test',
            'organization_id' => $organization->id,
            'role' => 'leader',
        ]);
    }

    public function test_trial_duration_must_be_seven_or_fourteen_days(): void
    {
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->postJson('/api/platform/organizations', [
            'name' => 'Bad Org',
            'code' => 'bad-org',
            'leader_name' => 'Leader',
            'leader_email' => 'bad@org.test',
            'trial_duration_days' => 10,
        ]);

        $response->assertUnprocessable();
    }

    public function test_recording_a_custom_tier_payment_sets_quota_columns_null(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create([
            'tier' => '1', 'agent_limit' => 5, 'monthly_message_quota' => 300, 'monthly_roleplay_quota' => 10,
        ]);

        $response = $this->actingAs($admin)->postJson("/api/platform/organizations/{$organization->id}/subscription-payments", [
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'tier_at_payment' => 'custom',
        ]);

        $response->assertCreated();
        $organization->refresh();
        $this->assertSame('custom', $organization->tier);
        $this->assertNull($organization->agent_limit);
        $this->assertNull($organization->monthly_message_quota);
        $this->assertNull($organization->monthly_roleplay_quota);
    }

    public function test_unlimited_tier_never_blocks_usage(): void
    {
        $organization = Organization::factory()->create([
            'monthly_message_quota' => null,
            'monthly_roleplay_quota' => null,
        ]);
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        $status = app(UsageService::class)->poolStatus($organization, 'chat');

        $this->assertSame('ok', $status['status']);
        $this->assertNull($status['limit']);
    }

    public function test_unlimited_agent_limit_never_blocks_new_agent_creation(): void
    {
        $organization = Organization::factory()->create(['agent_limit' => null]);
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
        User::factory()->count(50)->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        $response = $this->actingAs($leader)->postJson('/api/leader/agents', [
            'name' => 'Agent 51',
            'email' => 'agent51@jw.test',
        ]);

        $response->assertCreated();
    }

    public function test_expire_trials_suspends_only_unpaid_expired_trials(): void
    {
        $expiredNoPayment = Organization::factory()->create([
            'subscription_status' => 'trial',
            'status' => 'active',
            'trial_ends_at' => Carbon::now()->subDay(),
        ]);

        $expiredWithPayment = Organization::factory()->create([
            'subscription_status' => 'trial',
            'status' => 'active',
            'trial_ends_at' => Carbon::now()->subDay(),
        ]);
        $expiredWithPayment->subscriptionPayments()->create([
            'period_start' => Carbon::now()->subDays(5), 'period_end' => Carbon::now()->addDays(25), 'tier_at_payment' => '2',
        ]);

        $notYetExpired = Organization::factory()->create([
            'subscription_status' => 'trial',
            'status' => 'active',
            'trial_ends_at' => Carbon::now()->addDay(),
        ]);

        $this->artisan('platform:expire-trials')->assertSuccessful();

        $this->assertSame('inactive', $expiredNoPayment->fresh()->status);
        $this->assertSame('overdue', $expiredNoPayment->fresh()->subscription_status);
        $this->assertSame('active', $expiredWithPayment->fresh()->status);
        $this->assertSame('active', $notYetExpired->fresh()->status);
    }
}
