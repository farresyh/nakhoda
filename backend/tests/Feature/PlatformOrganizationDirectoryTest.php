<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PlatformOrganizationDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_matches_partial_name_or_code_case_insensitively_and_treats_punctuation_literally(): void
    {
        $this->signIn();
        $byName = $this->organization('100% Partners', 'partner-a');
        $byCode = $this->organization('Finance', 'PARTNER-B');
        $this->organization('1000 Advisors', 'not-a-match');

        $this->directory(['search' => 'pArTnEr'])
            ->assertJsonPath('directory.search_total', 2)
            ->assertJsonPath('organizations.0.id', $byName->id)
            ->assertJsonPath('organizations.1.id', $byCode->id);
        $this->directory(['search' => '100%'])
            ->assertJsonPath('directory.total', 1)
            ->assertJsonPath('organizations.0.id', $byName->id);
        $this->directory(['search' => '100_'])
            ->assertJsonPath('directory.total', 0)
            ->assertJsonCount(0, 'organizations');
    }

    public function test_pages_have_a_stable_name_id_order_and_legacy_clients_keep_the_complete_list(): void
    {
        $this->signIn();
        $ids = [];
        for ($i = 0; $i < 23; $i++) {
            $ids[] = $this->organization('Same display name', "org-{$i}")->id;
        }

        $first = $this->directory()->assertJsonPath('directory.page', 1)->assertJsonPath('directory.last_page', 3);
        $second = $this->directory(['page' => 2, 'direction' => 'desc'])->assertJsonPath('directory.page', 2);
        $last = $this->directory(['page' => 3])->assertJsonCount(3, 'organizations');
        $this->assertSame(array_slice($ids, 0, 10), array_column($first->json('organizations'), 'id'));
        $this->assertSame(array_slice($ids, 10, 10), array_column($second->json('organizations'), 'id'));
        $this->assertSame(array_slice($ids, 20), array_column($last->json('organizations'), 'id'));
        $this->directory(['per_page' => 25])->assertJsonCount(23, 'organizations')->assertJsonPath('directory.last_page', 1);
        $this->getJson('/api/platform/organizations')->assertOk()->assertJsonCount(23, 'organizations')->assertJsonMissingPath('directory');
    }

    public function test_backend_sorts_the_matching_directory_before_selecting_page(): void
    {
        $this->signIn();
        for ($i = 0; $i < 13; $i++) {
            $this->organization("Agent {$i}", "active-{$i}", ['status' => 'active', 'tier' => '1']);
        }
        $suspended = $this->organization('Zeta', 'suspended', ['status' => 'inactive', 'tier' => 'custom']);
        $this->directory(['sort' => 'status', 'direction' => 'desc'])
            ->assertJsonPath('organizations.0.id', $suspended->id)
            ->assertJsonPath('organizations.0.status', 'inactive');
        $this->directory(['sort' => 'tier', 'direction' => 'desc'])
            ->assertJsonPath('organizations.0.id', $suspended->id);
    }

    public function test_billing_counts_cover_the_full_search_and_a_filter_finds_an_org_beyond_page_one(): void
    {
        $this->signIn();
        $this->travelTo(Carbon::parse('2026-08-25 12:00:00 Asia/Kuala_Lumpur'));
        for ($i = 0; $i < 12; $i++) {
            $this->organization("Cohort A{$i}", "adult-{$i}");
        }
        $overdue = $this->organization('Cohort Z', 'late', ['status' => 'active']);
        $this->payment($overdue, '2026-08-04', '2026-08-24');
        $outside = $this->organization('Other group', 'out');
        $this->payment($outside, '2026-08-04', '2026-08-24');

        $this->directory(['search' => 'cohort'])
            ->assertJsonCount(10, 'organizations')
            ->assertJsonPath('directory.total', 13)
            ->assertJsonPath('directory.coverage_counts.overdue', 1)
            ->assertJsonPath('directory.coverage_counts.no_payment', 12);
        $this->directory(['search' => 'cohort', 'coverage' => 'overdue'])
            ->assertJsonCount(1, 'organizations')
            ->assertJsonPath('organizations.0.id', $overdue->id)
            ->assertJsonPath('organizations.0.status', 'active')
            ->assertJsonPath('directory.search_total', 13)
            ->assertJsonPath('directory.total', 1)
            ->assertJsonPath('directory.coverage_counts.no_payment', 12)
            ->assertJsonPath('directory.coverage_counts.overdue', 1);
        $this->directory(['search' => 'cohort', 'coverage' => 'due_soon'])
            ->assertJsonCount(0, 'organizations')
            ->assertJsonPath('directory.search_total', 13)
            ->assertJsonPath('directory.total', 0)
            ->assertJsonPath('directory.last_page', 1);
        $this->directory(['search' => 'cohort', 'page' => 3])
            ->assertJsonCount(0, 'organizations')
            ->assertJsonPath('directory.total', 13)
            ->assertJsonPath('directory.last_page', 2);
        $this->directory(['search' => 'no-matches'])
            ->assertJsonCount(0, 'organizations')
            ->assertJsonPath('directory.search_total', 0)
            ->assertJsonPath('directory.coverage_counts.overdue', 0);

        $this->assertDatabaseCount('subscription_payments', 2);
        $this->assertDatabaseHas('organizations', ['id' => $overdue->id, 'status' => 'active']);
    }

    public function test_nested_intervals_do_not_open_false_gaps_and_voids_never_extend_coverage(): void
    {
        $this->signIn();
        $this->travelTo(Carbon::parse('2026-08-25 12:00:00 Asia/Kuala_Lumpur'));
        $org = $this->organization('Renewal', 'continuity');
        $this->payment($org, '2026-08-01', '2026-09-20');
        $this->payment($org, '2026-09-05', '2026-09-09'); // Ends before the older, longer period.
        $this->payment($org, '2026-09-21', '2026-10-08');
        $this->payment($org, '2026-10-09', '2026-11-04', void: true);
        $this->payment($org, '2026-11-08', '2026-11-20');

        $legacy = $this->getJson('/api/platform/organizations')->assertOk()->json('organizations.0.billing_coverage');
        $this->directory(['coverage' => 'paid'])
            ->assertJsonPath('directory.coverage_counts.paid', 1)
            ->assertJsonPath('organizations.0.billing_coverage', $legacy)
            ->assertJsonPath('organizations.0.billing_coverage.status', 'paid')
            ->assertJsonPath('organizations.0.billing_coverage.paid_through', '2026-10-08')
            ->assertJsonPath('organizations.0.billing_coverage.next_period_start', '2026-11-08');
    }

    public function test_at_exact_trial_end_the_org_is_still_in_trial_until_the_next_instant(): void
    {
        $this->signIn();
        $this->organization('Trial', 'trial', ['subscription_status' => 'trial', 'trial_ends_at' => '2026-08-25 16:00:00']);
        $this->travelTo(Carbon::parse('2026-08-25 16:00:00 UTC'));
        $this->directory(['coverage' => 'trial'])
            ->assertJsonPath('organizations.0.billing_coverage.trial_ends_on', '2026-08-26');
        $this->travelTo(Carbon::parse('2026-08-25 16:00:01 UTC'));
        $this->directory(['coverage' => 'trial_ended'])
            ->assertJsonPath('organizations.0.billing_coverage.trial_ends_on', '2026-08-26');
    }

    public function test_paged_endpoint_validation_and_existing_platform_guard(): void
    {
        $uri = '/api/platform/organizations?directory=1';
        $this->getJson($uri)->assertUnauthorized();
        $leader = User::factory()->create(['role' => 'leader', 'organization_id' => $this->organization('Leader', 'leader')->id]);
        $this->actingAs($leader)->getJson($uri)->assertForbidden();

        $this->signIn();
        $this->getJson($uri.'&page=0&per_page=1000&sort=created_at&direction=up&coverage=late&search='.str_repeat('x', 121))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'coverage', 'sort', 'direction', 'page', 'per_page']);
    }

    private function directory(array $query = []): TestResponse
    {
        return $this->getJson('/api/platform/organizations?'.http_build_query(['directory' => 1] + $query))->assertOk();
    }

    private function signIn(): void
    {
        $this->actingAs(User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']));
    }

    private function organization(string $name, string $code, array $attributes = []): Organization
    {
        return Organization::factory()->create($attributes + [
            'name' => $name,
            'code' => $code,
            'subscription_status' => 'active',
            'trial_ends_at' => null,
        ]);
    }

    private function payment(Organization $org, string $start, string $end, bool $void = false): void
    {
        $payment = $org->subscriptionPayments()->create([
            'period_start' => $start,
            'period_end' => $end,
            'tier_at_payment' => '2',
        ]);
        if ($void) {
            $payment->forceFill(['voided_at' => now()])->save();
        }
    }
}
