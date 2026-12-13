<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\PaidSubscriptionAccessEvent;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\TestCase;

class PlatformPaidSubscriptionAccessTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'platform:reconcile-paid-subscriptions';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-12-12 16:00:00 UTC')); // 13th, Malaysia time.
    }

    private function organization(array $overrides = []): Organization
    {
        return Organization::factory()->create($overrides + [
            'status' => 'active', 'subscription_status' => 'active', 'tier' => '1',
        ]);
    }

    private function payment(Organization $org, string $start = '2026-12-01', string $end = '2026-12-12', string $tier = '1'): SubscriptionPayment
    {
        return $org->subscriptionPayments()->create([
            'period_start' => $start, 'period_end' => $end, 'tier_at_payment' => $tier,
            'amount' => '199.00', 'receipt_path' => 'receipts/synthetic/fixture.pdf',
        ]);
    }

    private function enable(): void
    {
        config(['billing.paid_subscription_expiry_enabled' => true]);
    }

    private function admin(): User
    {
        return User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
    }

    private function runSweep(): void
    {
        $this->artisan(self::COMMAND, ['--apply' => true])->assertSuccessful();
    }

    private function events(Organization $org): array
    {
        return PaidSubscriptionAccessEvent::query()->where('organization_id', $org->id)->orderBy('id')->pluck('action')->all();
    }

    public function test_apply_and_scheduling_default_off_and_dry_run_never_writes(): void
    {
        $org = $this->organization();
        $this->payment($org);
        $this->assertFalse(config('billing.paid_subscription_expiry_enabled'));
        $this->artisan('schedule:list')->doesntExpectOutputToContain(self::COMMAND)->assertSuccessful();
        $this->artisan(self::COMMAND, ['--apply' => true])
            ->expectsOutput('Paid subscription expiry is disabled. No changes applied.')->assertFailed();

        $this->enable();
        $this->artisan(self::COMMAND)
            ->expectsOutput('Dry run (no changes): would suspend 1, would restore 0, skipped 0.')->assertSuccessful();

        $this->assertSame('active', $org->fresh()->status);
        $this->assertSame([], $this->events($org));
    }

    public function test_default_off_preserves_manual_controls_and_existing_unpaid_trial_expiry(): void
    {
        $paid = $this->organization();
        $trial = $this->organization(['subscription_status' => 'trial', 'trial_ends_at' => now()->subSecond()]);
        $this->payment($paid);
        $this->assertFalse(config('billing.paid_subscription_expiry_enabled'));

        $this->actingAs($this->admin())->postJson("/api/platform/organizations/{$paid->id}/suspend")->assertOk()
            ->assertJsonPath('organization.status', 'inactive');
        $this->postJson("/api/platform/organizations/{$paid->id}/subscription-payments", [
            'period_start' => '2026-12-13', 'period_end' => '2027-01-12', 'tier_at_payment' => '2',
        ])->assertCreated();
        $this->assertSame('inactive', $paid->fresh()->status);
        $this->postJson("/api/platform/organizations/{$paid->id}/reactivate")->assertOk()
            ->assertJsonPath('organization.status', 'active');

        $this->artisan('platform:expire-trials')->assertSuccessful();
        $this->assertSame('inactive', $trial->fresh()->status);
        $this->assertSame('active', $paid->fresh()->status);
        $this->assertDatabaseCount('paid_subscription_access_events', 0);
    }

    public function test_last_malaysia_day_is_inclusive_and_only_trustworthy_past_coverage_suspends(): void
    {
        $this->enable();
        $past = $this->organization();
        $payment = $this->payment($past);
        $oldFields = $payment->fresh()->getRawOriginal();

        $contiguous = $this->organization();
        $this->payment($contiguous);
        $this->payment($contiguous, '2026-12-13', '2027-01-12');

        $conflict = $this->organization();
        $this->payment($conflict);
        $this->payment($conflict, tier: 'custom');

        $unrecorded = $this->organization();
        $trial = $this->organization(['subscription_status' => 'trial', 'trial_ends_at' => now()->subDay()]);
        $futureOnly = $this->organization();
        $this->payment($futureOnly, '2026-12-14', '2027-01-13');

        $this->travelTo(Carbon::parse('2026-12-12 15:59:59 UTC'));
        $this->runSweep();
        $this->assertSame('active', $past->fresh()->status);

        $this->travelTo(Carbon::parse('2026-12-12 16:00:00 UTC'));
        $this->runSweep();
        $this->runSweep();

        $this->assertSame('inactive', $past->fresh()->status);
        $this->assertSame('active', $past->fresh()->subscription_status);
        $event = PaidSubscriptionAccessEvent::query()->sole();
        $this->assertSame(PaidSubscriptionAccessEvent::EXPIRED, $event->action);
        $this->assertSame('2026-12-13', $event->as_of);
        $this->assertSame('2026-12-12', $event->paid_through);
        $this->assertNull($event->actor_id);
        foreach ([$contiguous, $conflict, $unrecorded, $trial, $futureOnly] as $excluded) {
            $this->assertSame('active', $excluded->fresh()->status);
        }
        $this->assertSame($oldFields, $payment->fresh()->getRawOriginal());
    }

    public function test_valid_future_renewal_allows_suspension_in_the_gap_and_restores_only_when_due(): void
    {
        $this->enable();
        $org = $this->organization();
        $this->payment($org);
        $this->payment($org, '2026-12-16', '2027-01-15');

        $this->actingAs($this->admin())->getJson('/api/platform/subscription-expiry-preview?filter=candidate')
            ->assertOk()->assertJsonPath('items.0.reason', 'coverage_gap')->assertJsonPath('items.0.next_period_start', '2026-12-16');

        $this->runSweep();
        $this->assertSame('inactive', $org->fresh()->status);
        $this->travelTo(Carbon::parse('2026-12-15 15:59:59 UTC'));
        $this->runSweep();
        $this->assertSame('inactive', $org->fresh()->status);
        $this->travelTo(Carbon::parse('2026-12-15 16:00:00 UTC'));
        $this->runSweep();
        $this->runSweep();
        $this->assertSame('active', $org->fresh()->status);
        $this->assertSame([PaidSubscriptionAccessEvent::EXPIRED, PaidSubscriptionAccessEvent::RENEWED], $this->events($org));
    }

    public function test_current_payment_and_correction_restore_only_system_owned_suspensions(): void
    {
        $this->enable();
        $paid = $this->organization();
        $fixed = $this->organization();
        $unattributed = $this->organization(['status' => 'inactive']);
        $this->payment($paid);
        $old = $this->payment($fixed);
        $this->payment($unattributed);
        $this->runSweep();

        $this->actingAs($this->admin());
        foreach ([$paid, $unattributed] as $org) {
            $this->postJson("/api/platform/organizations/{$org->id}/subscription-payments", [
                'period_start' => '2026-12-13', 'period_end' => '2027-01-12', 'tier_at_payment' => '1',
            ])->assertCreated();
        }
        $this->assertSame('active', $paid->fresh()->status);
        $this->assertSame('inactive', $unattributed->fresh()->status);
        $this->assertSame([], $this->events($unattributed));

        $this->patchJson("/api/platform/organizations/{$fixed->id}/subscription-payments/{$old->id}", [
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'tier_at_payment' => '1',
            'reason' => 'Synthetic correction to the recorded period.', 'expected_revision' => 1,
        ])->assertOk();
        $this->assertSame('active', $fixed->fresh()->status);
        $this->assertSame([PaidSubscriptionAccessEvent::EXPIRED, PaidSubscriptionAccessEvent::RENEWED], $this->events($fixed));
        $this->assertSame([PaidSubscriptionAccessEvent::EXPIRED, PaidSubscriptionAccessEvent::RENEWED], $this->events($paid));
    }

    public function test_voiding_a_conflicting_historical_duplicate_can_confirm_current_coverage(): void
    {
        $this->enable();
        $org = $this->organization();
        $this->payment($org);
        $this->runSweep();
        $duplicate = $this->payment($org, tier: 'custom');
        $this->actingAs($this->admin())->postJson("/api/platform/organizations/{$org->id}/subscription-payments", [
            'period_start' => '2026-12-13', 'period_end' => '2027-01-12', 'tier_at_payment' => '1',
        ])->assertCreated();
        $this->assertSame('inactive', $org->fresh()->status);

        $this->postJson("/api/platform/organizations/{$org->id}/subscription-payments/{$duplicate->id}/void", [
            'reason' => 'Synthetic duplicate correction.', 'expected_revision' => 1,
        ])->assertOk();
        $this->assertSame('active', $org->fresh()->status);
        $this->assertSame([PaidSubscriptionAccessEvent::EXPIRED, PaidSubscriptionAccessEvent::RENEWED], $this->events($org));
        $this->assertDatabaseCount('subscription_payments', 3);
    }

    public function test_manual_suspend_claims_control_even_when_automation_is_off_after_previous_expiry(): void
    {
        $this->enable();
        $org = $this->organization();
        $this->payment($org);
        $this->runSweep();
        $admin = $this->admin();
        config(['billing.paid_subscription_expiry_enabled' => false]);

        $this->actingAs($admin)->postJson("/api/platform/organizations/{$org->id}/subscription-payments", [
            'period_start' => '2026-12-13', 'period_end' => '2027-01-12', 'tier_at_payment' => '2',
        ])->assertCreated();
        $this->assertSame('inactive', $org->fresh()->status);
        $this->postJson("/api/platform/organizations/{$org->id}/suspend")->assertOk();
        $this->postJson("/api/platform/organizations/{$org->id}/suspend")->assertOk();
        $this->enable();
        $this->runSweep();

        $this->assertSame('inactive', $org->fresh()->status);
        $this->assertSame([PaidSubscriptionAccessEvent::EXPIRED, PaidSubscriptionAccessEvent::MANUAL_SUSPENDED], $this->events($org));
        $this->assertSame($admin->id, PaidSubscriptionAccessEvent::query()->latest('id')->firstOrFail()->actor_id);
    }

    public function test_manual_reactivation_protects_the_same_expired_period_but_not_a_new_lapse(): void
    {
        $this->enable();
        $org = $this->organization();
        $this->payment($org);
        $this->runSweep();
        $this->actingAs($this->admin())->postJson("/api/platform/organizations/{$org->id}/reactivate")->assertOk();
        $this->runSweep();
        $this->runSweep();
        $this->assertSame('active', $org->fresh()->status);
        $this->getJson('/api/platform/subscription-expiry-preview?filter=review')->assertOk()
            ->assertJsonPath('items.0.reason', 'manual_access_override');
        $this->assertSame([PaidSubscriptionAccessEvent::EXPIRED, PaidSubscriptionAccessEvent::MANUAL_RESTORED], $this->events($org));

        $this->postJson("/api/platform/organizations/{$org->id}/subscription-payments", [
            'period_start' => '2026-12-13', 'period_end' => '2027-01-12', 'tier_at_payment' => '1',
        ])->assertCreated();
        $this->travelTo(Carbon::parse('2027-01-12 16:00:00 UTC'));
        $this->runSweep();
        $this->assertSame('inactive', $org->fresh()->status);
        $this->assertSame([PaidSubscriptionAccessEvent::EXPIRED, PaidSubscriptionAccessEvent::MANUAL_RESTORED,
            PaidSubscriptionAccessEvent::EXPIRED], $this->events($org));
    }

    public function test_manual_restore_survives_reconciliation_of_the_same_temporarily_ambiguous_period(): void
    {
        $this->enable();
        $org = $this->organization();
        $this->payment($org);
        $this->runSweep();
        $duplicate = $this->payment($org, tier: '2');

        $this->actingAs($this->admin())->postJson("/api/platform/organizations/{$org->id}/reactivate")->assertOk();
        $this->patchJson("/api/platform/organizations/{$org->id}/subscription-payments/{$duplicate->id}", [
            'period_start' => '2026-12-01', 'period_end' => '2026-12-12', 'tier_at_payment' => '1',
            'reason' => 'Reconcile conflicting tiers for the same recorded period.', 'expected_revision' => 1,
        ])->assertOk();
        $this->runSweep();

        $this->assertSame('active', $org->fresh()->status);
        $this->assertSame([PaidSubscriptionAccessEvent::EXPIRED, PaidSubscriptionAccessEvent::MANUAL_RESTORED], $this->events($org));
    }

    public function test_batch_is_bounded_and_the_next_tick_catches_up(): void
    {
        $this->enable();
        foreach (Organization::factory()->count(101)->create(['subscription_status' => 'active']) as $org) {
            $this->payment($org);
        }

        $this->artisan(self::COMMAND, ['--apply' => true])
            ->expectsOutput('Batch limit reached; additional transitions may remain.')->assertSuccessful();
        $this->assertDatabaseCount('paid_subscription_access_events', 100);
        $this->runSweep();
        $this->assertDatabaseCount('paid_subscription_access_events', 101);
        $this->assertSame(0, Organization::query()->where('status', 'active')->count());
    }

    public function test_migration_rollback_refuses_to_discard_provenance(): void
    {
        $this->enable();
        $this->payment($this->organization());
        $this->runSweep();
        $migration = require database_path('migrations/2026_12_13_000002_create_paid_subscription_access_events.php');
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Cannot drop paid subscription access provenance.');
        $migration->down();
    }
}
