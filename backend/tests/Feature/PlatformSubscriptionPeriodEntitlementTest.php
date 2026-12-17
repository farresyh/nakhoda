<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\PaidSubscriptionAccessEvent;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Support\SubscriptionTierDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PlatformSubscriptionPeriodEntitlementTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private const COMMAND = 'platform:apply-subscription-periods';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-12-16 16:00:00 UTC'));
        $this->org = Organization::factory()->create(['tier' => 'custom', 'subscription_status' => 'active', ...SubscriptionTierDefaults::quotaFor('custom')]);
        $this->admin = User::factory()->create(['role' => 'platform_admin', 'organization_id' => null, 'status' => 'active']);
        $this->actingAs($this->admin);
    }

    private function enable(): void
    {
        config(['billing.service_period_enrollment' => true]);
    }

    private function url(): string
    {
        return "/api/platform/organizations/{$this->org->id}/subscription-payments";
    }

    private function period(string $start, string $end, string $tier): array
    {
        return ['period_start' => $start, 'period_end' => $end, 'tier_at_payment' => $tier, 'amount' => '15.00'];
    }

    private function current(): int
    {
        return $this->postJson($this->url(), $this->period('2026-12-01', '2026-12-31', 'custom'))
            ->assertCreated()->json('subscription_payment.id');
    }

    private function scheduled(string $tier = '1'): int
    {
        return $this->postJson($this->url(), $this->period('2027-01-01', '2027-01-31', $tier))
            ->assertCreated()->assertJsonPath('subscription_payment.effect.state', 'scheduled')->json('subscription_payment.id');
    }

    private function assertLive(string $tier): void
    {
        $this->assertDatabaseHas('organizations', ['id' => $this->org->id, 'tier' => $tier, ...SubscriptionTierDefaults::quotaFor($tier)]);
    }

    private function settle(): void
    {
        $this->artisan(self::COMMAND, ['--apply' => true])->assertSuccessful();
    }

    public function test_frozen_legacy_and_independent_rollout_are_explicit(): void
    {
        $this->assertFalse(config('billing.service_period_enrollment'));
        $this->current();
        $this->postJson($this->url(), $this->period('2027-01-01', '2027-01-31', '1'))->assertCreated()
            ->assertJsonPath('subscription_payment.effect', null);
        $this->assertLive('1'); // Legacy code's existing behavior, not a new backfill.
        $before = $this->org->fresh()->getRawOriginal();
        $this->enable();
        $this->settle();
        $this->assertSame($before, $this->org->fresh()->getRawOriginal());
        $this->assertDatabaseCount('subscription_payment_effects', 0);
    }

    public function test_prepayment_rolls_at_malaysia_midnight_once_even_if_expiry_or_enrollment_turned_off(): void
    {
        $this->enable();
        $this->current();
        $next = $this->scheduled();
        config(['billing.service_period_enrollment' => false]);
        $this->assertFalse(config('billing.paid_subscription_expiry_enabled'));
        $this->getJson("/api/platform/organizations/{$this->org->id}")->assertJsonPath('organization.service_period_billing', true);
        $this->org->update(['per_agent_fair_use_pct' => 24]);
        $this->travelTo(Carbon::parse('2026-12-31 15:59:59 UTC'));
        $this->settle();
        $this->assertLive('custom');
        $this->travelTo(Carbon::parse('2026-12-31 16:00:00 UTC'));
        $this->artisan(self::COMMAND)->expectsOutput('Dry run: 1 candidate(s). No changes made.')->assertSuccessful();
        $this->assertLive('custom');
        $this->settle();
        $this->assertLive('1');
        $this->assertSame(24, $this->org->fresh()->per_agent_fair_use_pct);
        $this->assertDatabaseHas('subscription_payment_effects', ['payment_id' => $next, 'state' => 'applied', 'due_on' => null]);
        $before = $this->org->fresh()->getRawOriginal();
        $this->settle();
        $this->assertSame($before, $this->org->fresh()->getRawOriginal());
        $this->assertDatabaseCount('paid_subscription_access_events', 0);
    }

    public function test_recorder_order_does_not_own_corrections_or_historical_receipts(): void
    {
        $this->enable();
        $current = $this->current();
        $next = $this->scheduled();
        $input = $this->period('2026-11-01', '2026-11-30', '1') + ['receipt_path' => "receipts/{$this->org->id}/test.pdf"];
        $past = $this->postJson($this->url(), $input)->assertCreated()->assertJsonPath('subscription_payment.effect.state', 'history')->json('subscription_payment.id');
        $this->patchJson($this->url()."/{$past}", [...$input, 'tier_at_payment' => '2', 'reason' => 'Fix historic tier', 'expected_revision' => 1])
            ->assertOk()->assertJsonPath('organization_entitlement_updated', false)->assertJsonPath('subscription_payment.receipt_path', $input['receipt_path']);
        $this->patchJson($this->url()."/{$next}", $this->period('2027-01-01', '2027-01-31', '3') + ['reason' => 'Future upgrade', 'expected_revision' => 1])
            ->assertOk()->assertJsonPath('organization_entitlement_updated', false)->assertJsonPath('subscription_payment.effect.state', 'scheduled');
        $this->assertLive('custom');
        $this->patchJson($this->url()."/{$current}", $this->period('2026-12-01', '2026-12-31', '2') + ['reason' => 'Correct current', 'expected_revision' => 1])
            ->assertOk()->assertJsonPath('organization_entitlement_updated', true);
        $this->assertLive('2');
        $this->travelTo(Carbon::parse('2027-01-15 00:00:00 UTC'));
        $this->settle();
        $this->assertLive('3');
        $this->assertDatabaseCount('subscription_payment_audit_events', 3);
        $this->assertDatabaseCount('subscription_payments', 3);
    }

    public function test_conflicting_overlaps_and_removing_the_only_current_period_roll_back(): void
    {
        $this->enable();
        $current = $this->current();
        $this->scheduled();
        $this->postJson($this->url(), $this->period('2026-12-31', '2027-01-05', '1'))->assertConflict()->assertJsonPath('code', 'payment_tier_overlap');
        $this->patchJson($this->url()."/{$current}", $this->period('2027-02-01', '2027-02-28', 'custom') + ['reason' => 'Shift', 'expected_revision' => 1])
            ->assertConflict()->assertJsonPath('code', 'unsafe_current_period_move');
        $this->postJson($this->url()."/{$current}/void", ['reason' => 'Remove', 'expected_revision' => 1])
            ->assertConflict()->assertJsonPath('code', 'unsafe_current_payment_void');
        $this->assertDatabaseCount('subscription_payments', 2);
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
        $this->assertLive('custom');
    }

    public function test_future_void_does_not_affect_current_grant_or_replay_stale_candidate(): void
    {
        $this->enable();
        $this->current();
        $next = $this->scheduled();
        $this->postJson($this->url()."/{$next}/void", ['reason' => 'Wrong booking', 'expected_revision' => 1])->assertOk();
        $this->travelTo(Carbon::parse('2027-01-12 00:00:00 UTC'));
        $this->assertDatabaseHas('subscription_payment_effects', ['payment_id' => $next, 'due_on' => null]);
        $this->assertNull(app(SubscriptionService::class)->applyDuePeriod($this->org->id, $next));
        $this->settle();
        $this->assertLive('custom');
        $this->assertDatabaseCount('subscription_payment_audit_events', 1);
    }

    public function test_date_correction_requeues_on_the_new_service_date_without_exposing_worker_metadata(): void
    {
        $this->enable();
        $this->current();
        $next = $this->scheduled();
        $this->patchJson($this->url()."/{$next}", $this->period('2027-02-01', '2027-02-28', '1') + ['reason' => 'February renewal', 'expected_revision' => 1])
            ->assertOk()->assertJsonPath('subscription_payment.effect', ['state' => 'scheduled']);
        $this->assertDatabaseHas('subscription_payment_effects', ['payment_id' => $next, 'due_on' => '2027-02-01']);
        $this->travelTo(Carbon::parse('2027-01-01 00:00:00 UTC'));
        $this->artisan(self::COMMAND)->expectsOutput('Dry run: 0 candidate(s). No changes made.')->assertSuccessful();
        $this->travelTo(Carbon::parse('2027-02-01 00:00:00 UTC'));
        $this->settle();
        $this->assertLive('1');
    }

    public function test_missed_entire_period_is_not_granted_and_overrides_are_protected(): void
    {
        $this->enable();
        $this->current();
        $old = $this->scheduled();
        $this->travelTo(Carbon::parse('2027-02-03 00:00:00 UTC'));
        $this->settle();
        $this->assertLive('custom');
        $this->assertDatabaseHas('subscription_payment_effects', ['payment_id' => $old, 'state' => 'history']);
        $this->org->update(['monthly_message_quota' => 888]);
        $this->postJson($this->url(), $this->period('2027-02-01', '2027-02-28', '2'))->assertConflict()->assertJsonPath('code', 'entitlement_conflict');
        $this->postJson($this->url(), $this->period('2027-02-01', '2027-02-28', 'custom'))->assertCreated();
        $this->assertSame(888, $this->org->fresh()->monthly_message_quota);
    }

    public function test_scheduled_plan_cannot_override_a_later_manual_limit_and_can_be_retried_after_review(): void
    {
        $this->enable();
        $this->current();
        $next = $this->scheduled();
        $this->org->update(['monthly_message_quota' => 888]);
        $this->travelTo(Carbon::parse('2027-01-01 00:00:00 UTC'));
        $this->artisan(self::COMMAND, ['--apply' => true])->assertFailed();
        $this->assertDatabaseHas('subscription_payment_effects', ['payment_id' => $next, 'state' => 'review']);
        $this->assertSame('custom', $this->org->fresh()->tier);
        $this->assertSame(888, $this->org->fresh()->monthly_message_quota);
        $this->settle(); // A review item cannot starve later scheduled items.
        $this->org->update(['monthly_message_quota' => null]);
        $this->artisan(self::COMMAND, ['--apply' => true, '--retry-payment' => (string) $next])->assertSuccessful();
        $this->assertLive('1');
    }

    public function test_future_renewal_does_not_remove_manual_suspension_or_restore_across_gap(): void
    {
        $this->enable();
        config(['billing.paid_subscription_expiry_enabled' => true]);
        $this->current();
        $this->postJson($this->url(), $this->period('2027-01-05', '2027-01-31', '2'))->assertCreated();
        $this->travelTo(Carbon::parse('2027-01-02 00:00:00 UTC'));
        $this->artisan('platform:reconcile-paid-subscriptions', ['--apply' => true])->assertSuccessful();
        $this->assertSame('inactive', $this->org->fresh()->status);
        $this->travelTo(Carbon::parse('2027-01-05 00:00:00 UTC'));
        $this->artisan('platform:reconcile-paid-subscriptions', ['--apply' => true])->assertSuccessful();
        $this->assertSame('inactive', $this->org->fresh()->status); // Wait for tier settlement even if workers run in reverse order.
        $this->settle();
        $this->assertSame('active', $this->org->fresh()->status);
        $this->assertLive('2');
        $this->assertSame([PaidSubscriptionAccessEvent::EXPIRED, PaidSubscriptionAccessEvent::RENEWED], PaidSubscriptionAccessEvent::orderBy('id')->pluck('action')->all());

        $this->postJson($this->url(), $this->period('2027-02-01', '2027-02-28', '3'))->assertCreated();
        $this->postJson("/api/platform/organizations/{$this->org->id}/suspend")->assertOk();
        $this->travelTo(Carbon::parse('2027-02-01 00:00:00 UTC'));
        $this->settle();
        $this->assertSame('inactive', $this->org->fresh()->status);
        $this->assertLive('3');
    }

    public function test_trial_and_paid_onboarding_require_a_current_first_period_without_half_creating_an_account(): void
    {
        $this->enable();
        $this->org->update(['subscription_status' => 'trial', 'trial_ends_at' => now()->subDay()]);
        $this->postJson($this->url(), $this->period('2027-01-01', '2027-01-31', '1'))->assertUnprocessable()->assertJsonValidationErrors(['period_start']);
        $this->artisan('platform:expire-trials')->assertSuccessful();
        $this->assertSame('inactive', $this->org->fresh()->status);
        $base = ['name' => 'Synthetic Agency', 'code' => 'qa-date-only', 'leader_name' => 'QA', 'leader_email' => 'qa-date@example.invalid', 'billing_mode' => 'paid'];
        $this->postJson('/api/platform/organizations', $base + $this->period('2026-11-01', '2026-11-30', '1'))->assertUnprocessable();
        $this->postJson('/api/platform/organizations', $base + $this->period('2027-01-01', '2027-01-31', '1'))->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['email' => $base['leader_email']]);
        $this->assertDatabaseMissing('organizations', ['code' => $base['code']]);
        $this->postJson('/api/platform/organizations', $base + $this->period('2026-12-17', '2026-12-17', 'custom'))->assertCreated()->assertJsonPath('organization.tier', 'custom');
    }

    public function test_advancing_a_renewal_into_today_sets_billing_like_recording_without_releasing_a_manual_hold(): void
    {
        $this->enable();
        $this->current();
        $next = $this->scheduled();
        $this->travelTo(Carbon::parse('2027-01-02 00:00:00 UTC'));
        $this->org->update(['subscription_status' => 'overdue', 'status' => 'inactive']);
        $this->patchJson($this->url()."/{$next}", $this->period('2027-01-02', '2027-02-02', '2') + ['reason' => 'Move renewal', 'expected_revision' => 1])
            ->assertOk()->assertJsonPath('subscription_payment.effect.state', 'applied');
        $this->assertSame('active', $this->org->fresh()->subscription_status);
        $this->assertSame('inactive', $this->org->fresh()->status);
        $this->assertLive('2');
    }

    public function test_legacy_duplicate_not_supporting_live_tier_can_be_voided_without_rewriting_the_real_receipt(): void
    {
        $old = $this->postJson($this->url(), $this->period('2026-12-01', '2026-12-31', '1'))->assertCreated()->json('subscription_payment.id');
        // Simulate existing duplicate predating the uniqueness guard.
        $kept = $this->org->subscriptionPayments()->create($this->period('2026-12-01', '2026-12-31', 'custom') + ['recorded_by' => $this->admin->id]);
        $this->org->refresh()->update(['tier' => 'custom', ...SubscriptionTierDefaults::quotaFor('custom')]);
        $this->enable();
        $this->scheduled();
        $this->postJson($this->url()."/{$old}/void", ['reason' => 'Incorrect older duplicate', 'expected_revision' => 1])->assertOk();
        $this->assertNull($kept->fresh()->voided_at);
        $this->assertLive('custom');
        $this->postJson($this->url()."/{$kept->id}/void", ['reason' => 'Unsafe cleanup', 'expected_revision' => 1])
            ->assertConflict()->assertJsonPath('code', 'unsafe_current_payment_void');
    }

    public function test_last_applied_past_period_is_protected_during_gap_even_with_future_and_historical_rows(): void
    {
        $this->enable();
        $last = $this->current();
        $this->postJson($this->url(), $this->period('2027-01-05', '2027-01-31', '2'))->assertCreated();
        $old = $this->postJson($this->url(), $this->period('2026-08-01', '2026-08-31', '3'))->assertCreated()->json('subscription_payment.id');
        $this->travelTo(Carbon::parse('2027-01-02 00:00:00 UTC'));
        // A bookkeeping correction after it elapsed must not erase the fact
        // this receipt last supplied the organization's live limits.
        $this->patchJson($this->url()."/{$last}", $this->period('2026-12-02', '2026-12-31', 'custom') + ['reason' => 'Historic day correction', 'expected_revision' => 1])->assertOk();
        $this->postJson($this->url()."/{$last}/void", ['reason' => 'Remove lapsed proof', 'expected_revision' => 2])->assertConflict();
        $this->postJson($this->url()."/{$old}/void", ['reason' => 'Old data correction', 'expected_revision' => 1])->assertOk();
        config(['billing.paid_subscription_expiry_enabled' => true]);
        $this->artisan('platform:reconcile-paid-subscriptions', ['--apply' => true])->assertSuccessful();
        $this->assertSame('inactive', $this->org->fresh()->status);
    }

    public function test_empty_additive_migration_preserves_prior_payments_and_refuses_to_drop_managed_state(): void
    {
        $p = $this->current();
        $before = SubscriptionPayment::find($p)->getRawOriginal();
        $migration = require database_path('migrations/2026_12_17_000001_create_subscription_payment_effects.php');
        $migrate = fn ($direction) => DB::transaction(fn () => $migration->{$direction}());
        $migrate('down');
        $migrate('up');
        $this->assertDatabaseCount('subscription_payment_effects', 0);
        $this->assertSame($before, SubscriptionPayment::find($p)->getRawOriginal());
        $this->enable();
        $this->scheduled();
        $this->expectException(\LogicException::class);
        $migrate('down');
    }
}
