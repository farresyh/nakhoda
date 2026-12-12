<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPaymentAuditEvent;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\TestCase;

class PlatformSubscriptionPaymentCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_migration_preserves_existing_duplicate_period_rows_and_their_receipts(): void
    {
        $migration = require database_path('migrations/2026_12_12_000001_add_subscription_payment_corrections.php');
        $migration->down();
        $org = Organization::factory()->create();
        $base = [
            'organization_id' => $org->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'amount' => '349.00',
            'recorded_by' => $this->platformAdmin()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        foreach (['1', 'custom'] as $tier) {
            DB::table('subscription_payments')->insert($base + [
                'tier_at_payment' => $tier,
                'receipt_path' => "receipts/{$org->id}/fixture-{$tier}.pdf",
            ]);
        }

        $readLegacyRows = fn () => DB::table('subscription_payments')
            ->where('organization_id', $org->id)
            ->orderBy('id')
            ->get(['id', 'organization_id', 'period_start', 'period_end', 'amount', 'recorded_by',
                'tier_at_payment', 'receipt_path', 'created_at', 'updated_at'])
            ->all();
        $before = $readLegacyRows();
        $migration->up();

        $this->assertEquals($before, $readLegacyRows());
        $this->assertSame([1, 1], DB::table('subscription_payments')
            ->where('organization_id', $org->id)->orderBy('id')->pluck('revision')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(2, DB::table('subscription_payments')
            ->where('organization_id', $org->id)->whereNull('voided_at')->count());
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
    }

    public function test_correcting_the_applied_payment_restores_unlimited_without_creating_a_new_payment_or_changing_access(): void
    {
        $recorder = $this->platformAdmin();
        $corrector = $this->platformAdmin();
        $org = Organization::factory()->create();
        $receipt = "receipts/{$org->id}/synthetic.pdf";
        $payment = $this->record($org, $recorder, ['amount' => '349.00', 'receipt_path' => $receipt]);

        $org->update([
            'status' => 'inactive', 'subscription_status' => 'overdue', 'per_agent_fair_use_pct' => 15,
        ]);

        $this->actingAs($corrector)->patchJson($this->url($org, $payment), [
            'period_start' => '2026-12-02',
            'period_end' => '2027-01-01',
            'tier_at_payment' => 'custom',
            'reason' => 'Recorded under the wrong tier and date.',
            'expected_revision' => 1,
            'amount' => '0.00',
            'receipt_path' => null,
        ])->assertOk()
            ->assertJsonPath('organization_entitlement_updated', true)
            ->assertJsonPath('subscription_payment.id', $payment->id)
            ->assertJsonPath('subscription_payment.amount', '349.00')
            ->assertJsonPath('subscription_payment.receipt_path', $receipt)
            ->assertJsonPath('subscription_payment.recorded_by', $recorder->id)
            ->assertJsonPath('subscription_payment.revision', 2)
            ->assertJsonPath('subscription_payment.audit_events.0.action', 'corrected')
            ->assertJsonPath('subscription_payment.audit_events.0.actor.id', $corrector->id)
            ->assertJsonPath('subscription_payment.audit_events.0.reason', 'Recorded under the wrong tier and date.')
            ->assertJsonPath('subscription_payment.audit_events.0.before.tier_at_payment', '1')
            ->assertJsonPath('subscription_payment.audit_events.0.before.period_start', '2026-12-01')
            ->assertJsonPath('subscription_payment.audit_events.0.before.organization_entitlement.agent_limit', 5)
            ->assertJsonPath('subscription_payment.audit_events.0.after.tier_at_payment', 'custom')
            ->assertJsonPath('subscription_payment.audit_events.0.after.period_end', '2027-01-01')
            ->assertJsonPath('subscription_payment.audit_events.0.after.organization_entitlement.agent_limit', null);

        $this->assertDatabaseCount('subscription_payments', 1);
        $this->assertDatabaseCount('subscription_payment_audit_events', 1);
        $this->assertNotNull(SubscriptionPaymentAuditEvent::sole()->created_at);
        $this->assertDatabaseHas('organizations', [
            'id' => $org->id,
            'tier' => 'custom',
            'agent_limit' => null,
            'monthly_message_quota' => null,
            'monthly_roleplay_quota' => null,
            'per_agent_fair_use_pct' => 15,
            'status' => 'inactive',
            'subscription_status' => 'overdue',
        ]);
    }

    public function test_history_edit_does_not_take_ownership_even_if_its_period_is_more_recent(): void
    {
        $admin = $this->platformAdmin();
        $org = Organization::factory()->create();
        $olderRecord = $this->record($org, $admin);
        $newerRecord = $this->record($org, $admin, [
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'tier_at_payment' => '2',
        ]);

        $this->patchJson($this->url($org, $olderRecord), $this->correction($olderRecord, [
            'tier_at_payment' => 'custom', 'period_end' => '2027-01-02',
        ]))->assertOk()
            ->assertJsonPath('organization_entitlement_updated', false)
            ->assertJsonPath('subscription_payment.tier_at_payment', 'custom');

        $this->assertSame('2', $org->fresh()->tier);
        $this->assertSame(10, $org->fresh()->agent_limit);

        $this->patchJson($this->url($org, $newerRecord), $this->correction($newerRecord, [
            'tier_at_payment' => '3',
        ]))->assertOk()->assertJsonPath('organization_entitlement_updated', true);

        $this->assertSame('3', $org->fresh()->tier);
    }

    public function test_manual_quota_is_not_overwritten_and_dates_can_still_be_corrected(): void
    {
        $admin = $this->platformAdmin();
        $org = Organization::factory()->create();
        $payment = $this->record($org, $admin);
        $org->update(['monthly_message_quota' => 888]);

        $this->patchJson($this->url($org, $payment), $this->correction($payment, [
            'tier_at_payment' => 'custom', 'period_end' => '2027-01-03',
        ]))->assertConflict()->assertJsonPath('code', 'entitlement_conflict');

        $this->assertSame(1, $payment->fresh()->revision);
        $this->assertSame('2026-12-31', $payment->fresh()->period_end->toDateString());
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
        $this->assertSame(888, $org->fresh()->monthly_message_quota);

        $this->patchJson($this->url($org, $payment), $this->correction($payment, [
            'period_end' => '2027-01-03',
        ]))->assertOk()->assertJsonPath('organization_entitlement_updated', false);

        $this->assertSame(888, $org->fresh()->monthly_message_quota);
    }

    public function test_stale_correction_or_void_does_not_clobber_a_concurrent_operators_edit(): void
    {
        $admin = $this->platformAdmin();
        $another = $this->platformAdmin();
        $org = Organization::factory()->create();
        $this->freezeTime();
        $payment = $this->record($org, $admin);

        $this->patchJson($this->url($org, $payment), $this->correction($payment, [
            'period_end' => '2027-01-03',
        ]))->assertOk()->assertJsonPath('subscription_payment.revision', 2);

        $this->actingAs($another)->patchJson($this->url($org, $payment), $this->correction($payment, [
            'tier_at_payment' => '2',
        ]))->assertConflict()->assertJsonPath('code', 'payment_revision_conflict');

        $this->postJson($this->url($org, $payment).'/void', [
            'expected_revision' => 1, 'reason' => 'Another operator requested a void.',
        ])->assertConflict()->assertJsonPath('code', 'payment_revision_conflict');

        $this->assertSame('2027-01-03', $payment->fresh()->period_end->toDateString());
        $this->assertNull($payment->fresh()->voided_at);
        $this->assertDatabaseCount('subscription_payment_audit_events', 1);
    }

    public function test_same_date_window_cannot_be_recorded_twice_or_created_by_a_correction(): void
    {
        $admin = $this->platformAdmin();
        $org = Organization::factory()->create();
        $payment = $this->record($org, $admin);

        $this->postJson($this->url($org), [
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'tier_at_payment' => '3',
        ])->assertConflict()->assertJsonPath('code', 'payment_period_conflict');

        $this->assertSame('1', $org->fresh()->tier);
        $this->assertDatabaseCount('subscription_payments', 1);

        $this->record($org, $admin, ['period_start' => '2027-01-01', 'period_end' => '2027-01-31']);
        $this->patchJson($this->url($org, $payment), $this->correction($payment, [
            'period_start' => '2027-01-01', 'period_end' => '2027-01-31',
        ]))->assertConflict()->assertJsonPath('code', 'payment_period_conflict');

        $this->assertDatabaseCount('subscription_payments', 2);
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
    }

    public function test_a_historical_record_can_be_voided_but_remains_in_history(): void
    {
        $admin = $this->platformAdmin();
        $org = Organization::factory()->create();
        $old = $this->record($org, $admin);
        $this->record($org, $admin, [
            'period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'tier_at_payment' => '2',
        ]);
        $org->update(['status' => 'inactive', 'subscription_status' => 'cancelled']);

        $url = $this->url($org, $old);
        $this->postJson($url.'/void', [
            'expected_revision' => 1, 'reason' => 'Historical record was entered in error.',
        ])->assertOk()
            ->assertJsonPath('organization_entitlement_updated', false)
            ->assertJsonPath('subscription_payment.voided_by', $admin->id)
            ->assertJsonPath('subscription_payment.revision', 2)
            ->assertJsonPath('subscription_payment.audit_events.0.action', 'voided')
            ->assertJsonPath('subscription_payment.audit_events.0.before.voided_at', null)
            ->assertJsonPath('subscription_payment.audit_events.0.after.voided_by', $admin->id);

        $this->getJson($this->url($org))->assertOk()
            ->assertJsonCount(2, 'subscription_payments')
            ->assertJsonPath('subscription_payments.1.id', $old->id)
            ->assertJsonPath('subscription_payments.1.audit_events.0.actor_id', $admin->id);

        $this->deleteJson($url)->assertMethodNotAllowed();
        $this->assertNotNull($old->fresh()->voided_at);
        $this->assertDatabaseHas('organizations', [
            'id' => $org->id, 'status' => 'inactive', 'subscription_status' => 'cancelled', 'tier' => '2',
        ]);
    }

    public function test_current_legacy_duplicate_can_be_voided_only_with_a_like_for_like_replacement(): void
    {
        $admin = $this->platformAdmin();
        $org = Organization::factory()->create();
        $kept = $this->record($org, $admin, ['amount' => '349.00']);

        // Simulate a pre-existing duplicate from before the new exact-period guard.
        $duplicate = $org->subscriptionPayments()->create([
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'tier_at_payment' => '1',
            'amount' => '349.00', 'recorded_by' => $admin->id,
        ]);
        $url = $this->url($org, $duplicate);

        $this->postJson($url.'/void', [
            'expected_revision' => 1, 'reason' => 'Confirmed duplicate.',
        ])->assertOk()->assertJsonPath('organization_entitlement_updated', false);

        $this->postJson($url.'/void', [
            'expected_revision' => 2, 'reason' => 'Do not void a second time.',
        ])->assertConflict()->assertJsonPath('code', 'payment_voided');

        $this->patchJson($url, $this->correction($duplicate, [
            'tier_at_payment' => '3', 'expected_revision' => 2,
        ]))->assertConflict()->assertJsonPath('code', 'payment_voided');

        $this->assertNotNull($duplicate->fresh()->voided_at);
        $this->assertNull($kept->fresh()->voided_at);
        $this->assertSame('1', $org->fresh()->tier);
        $this->assertDatabaseCount('subscription_payment_audit_events', 1);
    }

    public function test_void_of_the_current_payment_is_rejected_when_there_is_no_safe_replacement(): void
    {
        $admin = $this->platformAdmin();
        $org = Organization::factory()->create();
        $old = $this->record($org, $admin);
        $current = $this->record($org, $admin, [
            'period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'tier_at_payment' => 'custom',
        ]);

        $this->postJson($this->url($org, $current).'/void', [
            'expected_revision' => 1, 'reason' => 'Confirm this should not rewrite current entitlements.',
        ])->assertConflict()->assertJsonPath('code', 'unsafe_current_payment_void');

        $this->assertNull($old->fresh()->voided_at);
        $this->assertNull($current->fresh()->voided_at);
        $this->assertSame('custom', $org->fresh()->tier);
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
    }

    public function test_scope_role_reasons_dates_and_no_op_are_validated(): void
    {
        $admin = $this->platformAdmin();
        $org = Organization::factory()->create();
        $other = Organization::factory()->create();
        $payment = $this->record($org, $admin);
        $url = $this->url($org, $payment);
        $input = $this->correction($payment, ['period_end' => '2027-01-03']);

        $this->patchJson($this->url($other, $payment), $input)->assertNotFound();
        $this->postJson($this->url($other, $payment).'/void', [
            'expected_revision' => 1, 'reason' => 'Wrong organization.',
        ])->assertNotFound();
        $this->patchJson($url, $this->correction($payment))->assertUnprocessable()
            ->assertJsonValidationErrors('subscription_payment');
        $this->patchJson($url, array_replace($input, [
            'reason' => str_repeat('A', 501), 'period_end' => '2026-11-30',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['reason', 'period_end']);
        $this->postJson($url.'/void', [
            'reason' => '   ',
        ])->assertUnprocessable()->assertJsonValidationErrors(['reason', 'expected_revision']);

        $leader = User::factory()->create(['organization_id' => $org->id, 'role' => 'leader', 'status' => 'active']);
        $this->actingAs($leader)->patchJson($url, $input)->assertForbidden();
        $this->postJson($url.'/void', [
            'expected_revision' => 1, 'reason' => 'Not a platform operator.',
        ])->assertForbidden();
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
    }

    public function test_payment_and_entitlement_are_rolled_back_if_the_audit_write_fails(): void
    {
        $admin = $this->platformAdmin();
        $org = Organization::factory()->create();
        $payment = $this->record($org, $admin);
        SubscriptionPaymentAuditEvent::creating(fn () => throw new LogicException('Synthetic ledger failure.'));

        try {
            app(SubscriptionService::class)->correctPayment($org, $payment, $this->correction($payment, [
                'tier_at_payment' => 'custom',
            ]), $admin->id);
            $this->fail('A failed audit write must not return a successful correction.');
        } catch (LogicException $e) {
            $this->assertSame('Synthetic ledger failure.', $e->getMessage());
        }

        $this->assertSame('1', $org->fresh()->tier);
        $this->assertSame('1', $payment->fresh()->tier_at_payment);
        $this->assertSame(1, $payment->fresh()->revision);
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
    }

    public function test_an_audit_event_cannot_be_changed_through_eloquent(): void
    {
        $admin = $this->platformAdmin();
        $org = Organization::factory()->create();
        $payment = $this->record($org, $admin);
        $this->patchJson($this->url($org, $payment), $this->correction($payment, [
            'period_end' => '2027-01-03',
        ]))->assertOk();

        $this->expectException(LogicException::class);
        SubscriptionPaymentAuditEvent::sole()->update(['reason' => 'Overwrite previous audit reason.']);
    }

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'organization_id' => null, 'role' => 'platform_admin', 'status' => 'active',
        ]);
    }

    private function record(Organization $org, User $admin, array $overrides = []): SubscriptionPayment
    {
        $response = $this->actingAs($admin)->postJson($this->url($org), array_replace([
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'tier_at_payment' => '1',
        ], $overrides))->assertCreated();

        return SubscriptionPayment::query()->findOrFail($response->json('subscription_payment.id'));
    }

    private function correction(SubscriptionPayment $payment, array $overrides = []): array
    {
        return array_replace([
            'period_start' => $payment->period_start->toDateString(),
            'period_end' => $payment->period_end->toDateString(),
            'tier_at_payment' => $payment->tier_at_payment,
            'reason' => 'Confirmed correction.',
            'expected_revision' => $payment->revision,
        ], $overrides);
    }

    private function url(Organization $org, ?SubscriptionPayment $payment = null): string
    {
        $base = "/api/platform/organizations/{$org->id}/subscription-payments";

        return $payment === null ? $base : "{$base}/{$payment->id}";
    }
}
