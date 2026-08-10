<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-044 build order #2 — subscription_payments history table,
 * receipt presign, and the org suspend/reactivate actions. Also covers the
 * EnsureAccountIsActive extension (organizations.status is now actually
 * enforced — it previously wasn't, a real gap found while building this).
 */
class SubscriptionPaymentTest extends TestCase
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

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    public function test_platform_admin_can_record_a_payment_and_it_updates_org_state(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create(['tier' => '1', 'subscription_status' => 'trial']);

        $response = $this->actingAs($admin)->postJson("/api/platform/organizations/{$organization->id}/subscription-payments", [
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'amount' => 349.00,
            'tier_at_payment' => '2',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('subscription_payments', [
            'organization_id' => $organization->id,
            'tier_at_payment' => '2',
            'recorded_by' => $admin->id,
        ]);

        $organization->refresh();
        $this->assertSame('2', $organization->tier);
        $this->assertSame('active', $organization->subscription_status);
    }

    public function test_receipt_path_must_match_the_organizations_own_prefix(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $otherOrg = Organization::factory()->create();

        $response = $this->actingAs($admin)->postJson("/api/platform/organizations/{$organization->id}/subscription-payments", [
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'tier_at_payment' => '1',
            'receipt_path' => "receipts/{$otherOrg->id}/spoofed.pdf",
        ]);

        $response->assertForbidden();
    }

    public function test_payment_history_lists_newest_period_first(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();

        $organization->subscriptionPayments()->create([
            'period_start' => '2026-06-01', 'period_end' => '2026-06-30', 'tier_at_payment' => '1',
        ]);
        $organization->subscriptionPayments()->create([
            'period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'tier_at_payment' => '1', 'recorded_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->getJson("/api/platform/organizations/{$organization->id}/subscription-payments");

        $response->assertOk();
        $this->assertSame('2026-07-01', substr($response->json('subscription_payments.0.period_start'), 0, 10));
        // Regression check — SubscriptionPayment::recordedByUser() must NOT
        // be named recordedBy(): Eloquent snake_cases a relation method name
        // on serialization, which would silently collide with (and
        // overwrite) the raw recorded_by FK integer in the JSON response.
        // Caught live during this feature's own browser testing, not just
        // reasoned about — the frontend's "Recorded By" column read
        // undefined until this was fixed.
        $this->assertSame($admin->id, $response->json('subscription_payments.0.recorded_by'));
        $this->assertSame($admin->name, $response->json('subscription_payments.0.recorded_by_user.name'));
    }

    public function test_download_receipt_returns_a_url_for_a_stored_receipt(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $payment = $organization->subscriptionPayments()->create([
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'tier_at_payment' => '1',
            'receipt_path' => "receipts/{$organization->id}/some-receipt.pdf",
        ]);

        $response = $this->actingAs($admin)->getJson(
            "/api/platform/organizations/{$organization->id}/subscription-payments/{$payment->id}/download-receipt"
        );

        $response->assertOk();
        $this->assertNotEmpty($response->json('url'));
    }

    public function test_download_receipt_404s_when_no_receipt_was_uploaded(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $payment = $organization->subscriptionPayments()->create([
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'tier_at_payment' => '1',
        ]);

        $response = $this->actingAs($admin)->getJson(
            "/api/platform/organizations/{$organization->id}/subscription-payments/{$payment->id}/download-receipt"
        );

        $response->assertNotFound();
    }

    public function test_download_receipt_404s_for_a_payment_belonging_to_another_organization(): void
    {
        $admin = $this->platformAdmin();
        $organizationA = Organization::factory()->create();
        $organizationB = Organization::factory()->create();
        $payment = $organizationB->subscriptionPayments()->create([
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'tier_at_payment' => '1',
            'receipt_path' => "receipts/{$organizationB->id}/receipt.pdf",
        ]);

        $response = $this->actingAs($admin)->getJson(
            "/api/platform/organizations/{$organizationA->id}/subscription-payments/{$payment->id}/download-receipt"
        );

        $response->assertNotFound();
    }

    public function test_suspend_sets_organization_status_inactive(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create(['status' => 'active']);

        $response = $this->actingAs($admin)->postJson("/api/platform/organizations/{$organization->id}/suspend");

        $response->assertOk();
        $this->assertSame('inactive', $organization->fresh()->status);
    }

    public function test_suspended_organization_actually_blocks_its_leader(): void
    {
        $organization = Organization::factory()->create(['status' => 'inactive']);
        $leader = $this->leader($organization);

        $response = $this->actingAs($leader)->getJson('/api/me');

        $response->assertForbidden();
    }

    public function test_reactivate_restores_access(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create(['status' => 'inactive']);
        $leader = $this->leader($organization);

        $this->actingAs($admin)->postJson("/api/platform/organizations/{$organization->id}/reactivate")->assertOk();

        $this->actingAs($leader)->getJson('/api/me')->assertOk();
    }

    public function test_platform_admin_is_unaffected_by_organization_status_check(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->getJson('/api/me')->assertOk();
    }
}
