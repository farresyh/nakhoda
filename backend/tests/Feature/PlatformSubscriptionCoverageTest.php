<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformSubscriptionCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_soon_includes_day_zero_and_seven_using_the_malaysia_date(): void
    {
        $admin = $this->platformAdmin();
        $this->travelTo(Carbon::parse('2026-08-24 15:59:59 UTC'));
        $lastDay = $this->organization([['2026-08-01', '2026-08-25']]);
        $sevenDays = $this->organization([['2026-08-01', '2026-09-01']]);
        $eightDays = $this->organization([['2026-08-01', '2026-09-02']]);

        $this->assertSame('paid', $this->listAs($admin)[$sevenDays->id]['billing_coverage']['status']);

        // UTC is still Aug 24; the displayed coverage date has rolled to Aug 25 in MY.
        $this->travelTo(Carbon::parse('2026-08-24 16:00:00 UTC'));
        $rows = $this->listAs($admin);

        $this->assertSame('due_soon', $rows[$lastDay->id]['billing_coverage']['status']);
        $this->assertSame('2026-08-25', $rows[$lastDay->id]['billing_coverage']['paid_through']);
        $this->assertSame('due_soon', $rows[$sevenDays->id]['billing_coverage']['status']);
        $this->assertSame('paid', $rows[$eightDays->id]['billing_coverage']['status']);

        $this->travelTo(Carbon::parse('2026-08-25 16:00:00 UTC'));
        $this->assertSame('overdue', $this->listAs($admin)[$lastDay->id]['billing_coverage']['status']);
    }

    public function test_overlapping_and_adjacent_periods_extend_coverage_only_until_the_first_gap(): void
    {
        $this->travelTo(Carbon::parse('2026-08-25 12:00:00 Asia/Kuala_Lumpur'));
        $organization = $this->organization([
            ['2026-09-04', '2026-09-25'], // Cannot bridge the gap on Sep 3.
            ['2026-08-28', '2026-09-02'], // A booked renewal starts the day after the current period.
            ['2026-08-22', '2026-08-27'],
            ['2026-08-01', '2026-08-26'],
            ['2026-08-01', '2026-08-25'], // Same start and shorter; cannot truncate coverage.
        ]);

        $this->assertSame([
            'status' => 'paid',
            'paid_through' => '2026-09-02',
            'next_period_start' => '2026-09-04',
            'trial_ends_on' => null,
        ], $this->listAs($this->platformAdmin())[$organization->id]['billing_coverage']);
    }

    public function test_future_only_and_gap_are_not_counted_as_current_coverage(): void
    {
        $this->travelTo(Carbon::parse('2026-08-25 12:00:00 Asia/Kuala_Lumpur'));
        $future = $this->organization([['2026-09-01', '2026-09-30']]);
        $gap = $this->organization([
            ['2026-07-10', '2026-08-10'], ['2026-07-20', '2026-08-01'],
            ['2026-09-01', '2026-09-30'], ['2026-10-01', '2026-10-31'],
        ]);
        $overdue = $this->organization([['2026-07-01', '2026-08-24']]);
        $rows = $this->listAs($this->platformAdmin());

        $this->assertSame([
            'status' => 'upcoming', 'paid_through' => null, 'next_period_start' => '2026-09-01', 'trial_ends_on' => null,
        ], $rows[$future->id]['billing_coverage']);
        $this->assertSame([
            'status' => 'gap', 'paid_through' => '2026-08-10', 'next_period_start' => '2026-09-01', 'trial_ends_on' => null,
        ], $rows[$gap->id]['billing_coverage']);
        $this->assertSame([
            'status' => 'overdue', 'paid_through' => '2026-08-24', 'next_period_start' => null, 'trial_ends_on' => null,
        ], $rows[$overdue->id]['billing_coverage']);
    }

    public function test_unpaid_orgs_distinguish_trial_expiration_and_missing_payment_record(): void
    {
        $this->travelTo(Carbon::parse('2026-08-24 16:00:00 UTC'));
        $trial = $this->organization([], ['subscription_status' => 'trial', 'trial_ends_at' => '2026-08-25T16:00:00Z']);
        $expired = $this->organization([], ['subscription_status' => 'overdue', 'trial_ends_at' => '2026-08-24T14:00:00Z']);
        $unrecorded = $this->organization([]);
        $trialWithoutDate = $this->organization([], ['subscription_status' => 'trial']);
        $rows = $this->listAs($this->platformAdmin());

        $this->assertSame([
            'status' => 'trial', 'paid_through' => null, 'next_period_start' => null, 'trial_ends_on' => '2026-08-26',
        ], $rows[$trial->id]['billing_coverage']);
        $this->assertSame([
            'status' => 'trial_ended', 'paid_through' => null, 'next_period_start' => null, 'trial_ends_on' => '2026-08-24',
        ], $rows[$expired->id]['billing_coverage']);
        $this->assertSame('no_payment', $rows[$unrecorded->id]['billing_coverage']['status']);
        $this->assertSame('no_payment', $rows[$trialWithoutDate->id]['billing_coverage']['status']);
    }

    public function test_coverage_list_is_batched_read_only_and_does_not_expose_payment_details(): void
    {
        $this->travelTo(Carbon::parse('2026-08-25 12:00:00 Asia/Kuala_Lumpur'));
        $admin = $this->platformAdmin();
        $organization = $this->organization([['2026-08-01', '2026-12-31']], ['status' => 'inactive']);
        Organization::factory()->count(4)->create();

        DB::enableQueryLog();
        try {
            $rows = $this->listAs($admin);
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(5, $rows);
        $this->assertCount(1, $queries->filter(fn (string $query) => str_contains($query, 'subscription_payments')));
        $this->assertTrue($queries->every(fn (string $query) => preg_match('/^\s*(SELECT|WITH)\b/i', $query) === 1));
        $this->assertSame('inactive', $rows[$organization->id]['status']);
        $this->assertSame('active', $rows[$organization->id]['subscription_status']);
        $this->assertSame('paid', $rows[$organization->id]['billing_coverage']['status']);
        $this->assertArrayNotHasKey('subscription_payments', $rows[$organization->id]);
        $this->assertStringNotContainsString('synthetic-receipt', json_encode($rows, JSON_THROW_ON_ERROR));
        $this->assertDatabaseCount('subscription_payments', 1);
        $this->assertDatabaseHas('organizations', ['id' => $organization->id, 'status' => 'inactive', 'subscription_status' => 'active']);
    }

    public function test_voided_periods_do_not_extend_current_or_fill_historical_coverage(): void
    {
        $this->travelTo(Carbon::parse('2026-08-25 12:00:00 Asia/Kuala_Lumpur'));
        $organization = $this->organization([['2026-07-01', '2026-08-20'], ['2026-08-21', '2026-09-20']]);
        $organization->subscriptionPayments()->firstOrFail()->forceFill(['voided_at' => now()])->save();
        $voided = $this->organization([['2026-07-01', '2026-07-20']]);
        $voided->subscriptionPayments()->firstOrFail()->forceFill(['voided_at' => now()])->save();
        $rows = $this->listAs($this->platformAdmin());

        $this->assertSame([
            'status' => 'overdue', 'paid_through' => '2026-08-20', 'next_period_start' => null, 'trial_ends_on' => null,
        ], $rows[$organization->id]['billing_coverage']);
        $this->assertSame('no_payment', $rows[$voided->id]['billing_coverage']['status']);
    }

    public function test_existing_platform_list_guard_rejects_leaders_and_unauthenticated_users(): void
    {
        $this->getJson('/api/platform/organizations')->assertUnauthorized();
        $organization = $this->organization([['2026-08-01', '2026-08-31']]);
        $leader = User::factory()->create(['role' => 'leader', 'organization_id' => $organization->id]);

        $this->actingAs($leader)->getJson('/api/platform/organizations')->assertForbidden();
    }

    private function platformAdmin(): User
    {
        return User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
    }

    private function organization(array $periods, array $attributes = []): Organization
    {
        $organization = Organization::factory()->create($attributes + ['subscription_status' => 'active', 'trial_ends_at' => null]);
        foreach ($periods as [$start, $end]) {
            $organization->subscriptionPayments()->create([
                'period_start' => $start,
                'period_end' => $end,
                'tier_at_payment' => '2',
                'amount' => 650,
                'receipt_path' => "receipts/{$organization->id}/synthetic-receipt.pdf",
            ]);
        }

        return $organization;
    }

    private function listAs(User $actor): array
    {
        $response = $this->actingAs($actor)->getJson('/api/platform/organizations')->assertOk();

        return array_column($response->json('organizations'), null, 'id');
    }
}
