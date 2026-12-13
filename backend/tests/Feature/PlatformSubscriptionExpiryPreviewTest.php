<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PlatformSubscriptionExpiryPreviewTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/platform/subscription-expiry-preview';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-12-19 16:00:00 UTC')); // Dec 20 in Malaysia.
    }

    private function admin(): User
    {
        return User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
    }

    private function organization(array $attributes = []): Organization
    {
        return Organization::factory()->create($attributes + ['subscription_status' => 'active', 'status' => 'active']);
    }

    private function payment(
        Organization $organization,
        string $start = '2026-12-01',
        string $end = '2026-12-12',
        string $tier = '1',
        bool $void = false,
    ): void {
        $payment = $organization->subscriptionPayments()->create([
            'period_start' => $start,
            'period_end' => $end,
            'tier_at_payment' => $tier,
            'amount' => '199.00',
            'receipt_path' => 'receipts/fixture/preview-test.pdf',
        ]);
        if ($void) {
            $payment->forceFill(['voided_at' => now()])->save();
        }
    }

    private function preview(array $query = []): TestResponse
    {
        return $this->getJson(self::URL.($query === [] ? '' : '?'.http_build_query($query)));
    }

    public function test_grace_uses_an_inclusive_paid_through_date_and_the_malaysia_calendar(): void
    {
        $organization = $this->organization();
        $this->payment($organization);
        $this->actingAs($this->admin());

        $this->travelTo(Carbon::parse('2026-12-12 15:59:59 UTC'));
        $this->preview(['grace_days' => 0])->assertOk()
            ->assertJsonPath('as_of', '2026-12-12')
            ->assertJsonPath('items.0.paid_through', '2026-12-12')
            ->assertJsonPath('items.0.status', 'covered');

        $this->travelTo(Carbon::parse('2026-12-12 16:00:00 UTC'));
        $this->preview(['grace_days' => 0])->assertOk()
            ->assertJsonPath('as_of', '2026-12-13')->assertJsonPath('items.0.status', 'candidate');

        $this->travelTo(Carbon::parse('2026-12-19 15:59:59 UTC'));
        $this->preview(['grace_days' => 7])->assertOk()
            ->assertJsonPath('as_of', '2026-12-19')->assertJsonPath('grace_days', 7)
            ->assertJsonPath('items.0.status', 'in_grace')->assertJsonPath('items.0.reason', 'within_grace_period');

        $this->travelTo(Carbon::parse('2026-12-19 16:00:00 UTC'));
        $this->preview()->assertOk()
            ->assertJsonPath('as_of', '2026-12-20')->assertJsonPath('grace_days', 0)
            ->assertJsonPath('items.0.status', 'candidate')->assertJsonPath('items.0.reason', 'paid_coverage_ended');

        $this->preview(['grace_days' => 30])->assertOk()->assertJsonPath('items.0.status', 'in_grace');
    }

    public function test_a_trustworthy_future_gap_is_a_candidate_but_uncertain_history_is_not(): void
    {
        $past = $this->organization();
        $this->payment($past);
        $this->payment($past, tier: '1'); // Same dates and tier: does not contradict coverage.
        $this->payment($past, tier: 'custom', void: true);
        $this->payment($past, '2026-12-13', '2027-01-12', void: true);

        $adjacent = $this->organization();
        $this->payment($adjacent, end: '2026-12-19');
        $this->payment($adjacent, '2026-12-20', '2027-01-19');

        $gap = $this->organization();
        $this->payment($gap);
        $this->payment($gap, '2026-12-24', '2027-01-23');

        $upcoming = $this->organization();
        $this->payment($upcoming, '2026-12-24', '2027-01-23');

        $conflict = $this->organization();
        $this->payment($conflict);
        $this->payment($conflict, tier: 'custom');

        $backwards = $this->organization();
        $this->payment($backwards, '2026-12-13', '2026-12-12');

        $suspended = $this->organization(['status' => 'inactive']);
        $this->payment($suspended);

        $trial = $this->organization(['subscription_status' => 'trial']);
        $expiredTrial = $this->organization([
            'subscription_status' => 'overdue',
            'trial_ends_at' => now()->subDay(),
        ]);

        $voidOnly = $this->organization();
        $this->payment($voidOnly, void: true);

        $billedTrialWithVoidOnly = $this->organization([
            'subscription_status' => 'overdue',
            'trial_ends_at' => now()->subDay(),
        ]);
        $this->payment($billedTrialWithVoidOnly, void: true);

        $trialWithPayment = $this->organization(['subscription_status' => 'trial']);
        $this->payment($trialWithPayment);

        $cancelled = $this->organization(['subscription_status' => 'cancelled']);

        $payload = $this->actingAs($this->admin())->preview(['grace_days' => 0])->assertOk()
            ->assertJsonPath('counts.candidate', 2)->assertJsonPath('total', 13)->json('items');
        $byId = collect($payload)->keyBy('id');

        $this->assertSame('candidate', $byId[$past->id]['status']);
        $this->assertSame('2026-12-12', $byId[$past->id]['paid_through']);
        $this->assertNull($byId[$past->id]['next_period_start']);

        $this->assertSame('covered', $byId[$adjacent->id]['status']);
        $this->assertSame('coverage_current', $byId[$adjacent->id]['reason']);
        $this->assertSame('2027-01-19', $byId[$adjacent->id]['paid_through']);

        $this->assertSame('candidate', $byId[$gap->id]['status']);
        $this->assertSame('coverage_gap', $byId[$gap->id]['reason']);
        $this->assertSame('2026-12-12', $byId[$gap->id]['paid_through']);
        $this->assertSame('2026-12-24', $byId[$gap->id]['next_period_start']);

        $this->assertSame('review', $byId[$upcoming->id]['status']);
        $this->assertSame('future_coverage_only', $byId[$upcoming->id]['reason']);
        $this->assertNull($byId[$upcoming->id]['paid_through']);
        $this->assertSame('2026-12-24', $byId[$upcoming->id]['next_period_start']);

        $this->assertSame('review', $byId[$conflict->id]['status']);
        $this->assertSame('conflicting_payment_tiers', $byId[$conflict->id]['reason']);

        $this->assertSame('review', $byId[$backwards->id]['status']);
        $this->assertSame('billing_state_unconfirmed', $byId[$backwards->id]['reason']);
        $this->assertNull($byId[$backwards->id]['paid_through']);

        $this->assertSame('already_suspended', $byId[$suspended->id]['status']);
        $this->assertSame('access_inactive', $byId[$suspended->id]['reason']);

        foreach ([$trial, $expiredTrial] as $unpaid) {
            $this->assertSame('not_applicable', $byId[$unpaid->id]['status']);
            $this->assertSame('unpaid_trial', $byId[$unpaid->id]['reason']);
        }
        $this->assertSame('review', $byId[$voidOnly->id]['status']);
        $this->assertSame('missing_payment_history', $byId[$voidOnly->id]['reason']);
        $this->assertSame('review', $byId[$billedTrialWithVoidOnly->id]['status']);
        $this->assertSame('missing_payment_history', $byId[$billedTrialWithVoidOnly->id]['reason']);
        $this->assertSame('review', $byId[$trialWithPayment->id]['status']);
        $this->assertSame('billing_state_unconfirmed', $byId[$trialWithPayment->id]['reason']);
        $this->assertSame('not_applicable', $byId[$cancelled->id]['status']);
        $this->assertSame('no_paid_subscription', $byId[$cancelled->id]['reason']);
    }

    public function test_counts_and_pages_are_consistent_and_the_preview_does_not_write(): void
    {
        $paidIds = [];
        for ($i = 0; $i < 27; $i++) {
            $organization = $this->organization(['name' => 'Same name']);
            $this->payment($organization);
            $paidIds[] = $organization->id;
        }
        $this->organization(); // Active flag without a payment is a review case.
        $this->actingAs($this->admin());
        $snapshot = fn () => [
            Organization::query()->orderBy('id')->get()->map->getRawOriginal()->all(),
            DB::table('subscription_payments')->orderBy('id')->get()->all(),
            DB::table('subscription_payment_audit_events')->count(),
        ];
        $before = $snapshot();

        DB::enableQueryLog();
        try {
            $first = $this->preview(['filter' => 'candidate'])->assertOk()
                ->assertJsonPath('page', 1)->assertJsonPath('last_page', 2)->assertJsonPath('total', 27)
                ->assertJsonCount(25, 'items');
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertCount(1, $queries->filter(fn (string $query) => str_contains($query, 'questionable_periods')));
        $this->assertTrue($queries->every(fn (string $query) => preg_match('/^\s*(SELECT|WITH)\b/i', $query) === 1));
        $this->assertSame(array_slice($paidIds, 0, 25), array_column($first->json('items'), 'id'));

        $first->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(
            ['id', 'name', 'code', 'status', 'reason', 'paid_through', 'next_period_start'],
            array_keys($first->json('items.0')),
        );
        $expectedCounts = ['candidate' => 27, 'review' => 1, 'already_suspended' => 0, 'in_grace' => 0, 'covered' => 0, 'not_applicable' => 0];
        $first->assertJsonPath('counts', $expectedCounts);

        $last = $this->preview(['filter' => 'candidate', 'page' => 2])->assertOk()
            ->assertJsonPath('counts', $expectedCounts)->assertJsonPath('page', 2)->assertJsonCount(2, 'items');
        $this->assertSame(array_slice($paidIds, 25), array_column($last->json('items'), 'id'));

        $this->preview(['filter' => 'review'])->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('counts', $expectedCounts)->assertJsonPath('items.0.reason', 'missing_payment_history');
        $this->preview(['filter' => 'covered', 'page' => 2])->assertOk()
            ->assertJsonPath('counts', $expectedCounts)->assertJsonPath('total', 0)->assertJsonPath('last_page', 1)
            ->assertJsonCount(0, 'items');
        $this->assertEquals($before, $snapshot());
    }

    public function test_preview_requires_the_existing_platform_admin_guard_and_valid_options(): void
    {
        $this->preview()->assertUnauthorized();
        $organization = $this->organization();
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
        $this->actingAs($leader)->preview()->assertForbidden();

        $this->actingAs($this->admin())->preview(['filter' => 'unknown', 'page' => 0, 'grace_days' => 31])
            ->assertUnprocessable()->assertJsonValidationErrors(['filter', 'page', 'grace_days']);
        $this->preview(['grace_days' => -1])->assertUnprocessable()->assertJsonValidationErrors(['grace_days']);
    }

    public function test_empty_preview_provides_zero_facets_and_no_items(): void
    {
        $this->actingAs($this->admin())->preview()->assertOk()->assertJsonPath('as_of', '2026-12-20')
            ->assertJsonPath('total', 0)->assertJsonPath('page', 1)->assertJsonPath('last_page', 1)
            ->assertJsonPath('counts', ['candidate' => 0, 'review' => 0, 'already_suspended' => 0, 'in_grace' => 0, 'covered' => 0, 'not_applicable' => 0])
            ->assertJsonCount(0, 'items');
    }
}
