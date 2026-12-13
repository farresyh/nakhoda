<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** ADR-044 #6, #8, #9: existing policy stays separate from paid entitlement. */
class PlatformTrialExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-13 16:00:00 UTC'));
        Http::preventStrayRequests();
    }

    private function overdueTrial(array $attributes = []): Organization
    {
        return Organization::factory()->create($attributes + [
            'status' => 'active',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->subSecond(),
        ]);
    }

    public function test_only_expired_trials_without_any_recorded_payment_are_suspended(): void
    {
        $unpaid = $this->overdueTrial();
        $manuallySuspended = $this->overdueTrial(['status' => 'inactive']);
        $exactBoundary = $this->overdueTrial(['trial_ends_at' => now()]);
        $notYetExpired = $this->overdueTrial(['trial_ends_at' => now()->addDay()]);
        $noDeadline = $this->overdueTrial(['trial_ends_at' => null]);
        $previouslyPaid = $this->overdueTrial();
        $legacyVoided = $this->overdueTrial();
        $overdueCustomer = $this->overdueTrial(['subscription_status' => 'overdue']);
        foreach ([$previouslyPaid, $legacyVoided, $overdueCustomer] as $org) {
            $payment = $org->subscriptionPayments()->create([
                'period_start' => '2026-11-01',
                'period_end' => '2026-11-30',
                'tier_at_payment' => '2',
            ]);
            if ($org->id === $legacyVoided->id) {
                $payment->forceFill(['voided_at' => now()])->save();
            }
        }

        $this->artisan('platform:expire-trials')
            ->expectsOutputToContain("Suspended (trial expired, no payment recorded): {$unpaid->name}")
            ->assertSuccessful();

        foreach ([$unpaid, $manuallySuspended] as $org) {
            $this->assertSame('inactive', $org->fresh()->status);
            $this->assertSame('overdue', $org->fresh()->subscription_status);
        }
        foreach ([$exactBoundary, $notYetExpired, $noDeadline, $previouslyPaid, $legacyVoided] as $org) {
            $this->assertSame('active', $org->fresh()->status);
            $this->assertSame('trial', $org->fresh()->subscription_status);
        }
        $this->assertSame('active', $overdueCustomer->fresh()->status);
        $this->assertSame('overdue', $overdueCustomer->fresh()->subscription_status);
        $this->assertDatabaseCount('subscription_payments', 3);
    }

    public function test_repeating_a_completed_sweep_does_not_rewrite_organizations(): void
    {
        $organization = $this->overdueTrial();
        $this->artisan('platform:expire-trials')->assertSuccessful();
        $snapshot = $organization->fresh()->getRawOriginal();

        $this->travel(1)->second();
        $this->artisan('platform:expire-trials')->expectsOutput('No expired trials found.')->assertSuccessful();

        $this->assertSame($snapshot, $organization->fresh()->getRawOriginal());
    }

    public function test_payment_after_committed_expiry_changes_billing_without_reactivating_access(): void
    {
        $admin = User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
        $expired = $this->overdueTrial();
        $this->artisan('platform:expire-trials')->assertSuccessful();

        $this->actingAs($admin)->postJson("/api/platform/organizations/{$expired->id}/subscription-payments", [
            'period_start' => '2026-12-13',
            'period_end' => '2027-01-12',
            'tier_at_payment' => '2',
        ])->assertCreated();

        $this->artisan('platform:expire-trials')->expectsOutput('No expired trials found.')->assertSuccessful();
        $this->assertSame('inactive', $expired->fresh()->status);
        $this->assertSame('active', $expired->fresh()->subscription_status);
        $this->assertSame(1, $expired->subscriptionPayments()->count());
    }

    public function test_the_command_processes_more_than_one_candidate_batch(): void
    {
        $trials = Organization::factory()->count(102)->create([
            'status' => 'active',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->subSecond(),
        ]);

        $this->artisan('platform:expire-trials')->assertSuccessful();

        $this->assertSame(102, Organization::query()->whereKey($trials->modelKeys())
            ->where('status', 'inactive')->where('subscription_status', 'overdue')->count());
    }

    public function test_the_current_trial_remains_eligible_if_its_write_rolls_back(): void
    {
        $organization = $this->overdueTrial();
        $fail = true;
        Organization::updated(function (Organization $updated) use ($organization, &$fail): void {
            if ($fail && $updated->id === $organization->id) {
                throw new RuntimeException('Synthetic post-update failure.');
            }
        });

        try {
            Artisan::call('platform:expire-trials');
            $this->fail('The command did not surface the synthetic failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('Synthetic post-update failure.', $e->getMessage());
        }

        $this->assertSame('active', $organization->fresh()->status);
        $this->assertSame('trial', $organization->fresh()->subscription_status);

        $fail = false;
        $this->artisan('platform:expire-trials')->assertSuccessful();
        $this->assertSame('inactive', $organization->fresh()->status);
        $this->assertSame('overdue', $organization->fresh()->subscription_status);
    }
}
