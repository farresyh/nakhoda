<?php

namespace Tests\Feature;

use App\Models\LlmProviderBalance;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * docs/adr.md ADR-069 #7 — Platform Admin "Balance Provider" page.
 */
class PlatformLlmBalanceTest extends TestCase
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

    public function test_index_returns_all_5_providers_with_null_latest_when_never_recorded(): void
    {
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->getJson('/api/platform/llm-provider-balances')->assertOk();

        $balances = $response->json('balances');
        $this->assertEqualsCanonicalizing(
            ['deepseek', 'openai_embedding', 'openai_roleplay', 'deepinfra', 'elevenlabs'],
            array_keys($balances)
        );
        $this->assertNull($balances['openai_embedding']['latest']);
        $this->assertSame([], $balances['openai_embedding']['history']);
    }

    public function test_index_returns_the_most_recent_entry_as_latest(): void
    {
        $admin = $this->platformAdmin();
        LlmProviderBalance::factory()->create(['provider' => 'deepinfra', 'amount' => 10.5, 'created_at' => now()->subDays(3)]);
        LlmProviderBalance::factory()->create(['provider' => 'deepinfra', 'amount' => 8.25, 'created_at' => now()->subDay()]);

        $response = $this->actingAs($admin)->getJson('/api/platform/llm-provider-balances')->assertOk();

        $deepinfra = $response->json('balances.deepinfra');
        $this->assertSame('8.2500', $deepinfra['latest']['amount']);
        $this->assertCount(2, $deepinfra['history']);
    }

    public function test_platform_admin_can_manually_record_a_balance(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->postJson('/api/platform/llm-provider-balances', [
            'provider' => 'openai_roleplay',
            'amount' => 42.5,
            'note' => 'Checked OpenAI dashboard',
        ])->assertCreated();

        $balance = LlmProviderBalance::first();
        $this->assertSame('openai_roleplay', $balance->provider);
        $this->assertSame($admin->id, $balance->recorded_by);
        $this->assertSame('Checked OpenAI dashboard', $balance->note);
    }

    public function test_manual_entry_rejects_an_unknown_provider(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->postJson('/api/platform/llm-provider-balances', [
            'provider' => 'anthropic',
            'amount' => 10,
        ])->assertStatus(422);
    }

    public function test_manual_entries_are_never_overwritten_each_becomes_a_new_history_row(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->postJson('/api/platform/llm-provider-balances', ['provider' => 'deepinfra', 'amount' => 10]);
        $this->actingAs($admin)->postJson('/api/platform/llm-provider-balances', ['provider' => 'deepinfra', 'amount' => 9.5]);

        $this->assertSame(2, LlmProviderBalance::where('provider', 'deepinfra')->count());
    }

    public function test_refresh_deepseek_calls_the_live_api_and_records_the_result(): void
    {
        config(['services.deepseek.key' => 'ds-test-key']);
        Http::fake([
            'api.deepseek.com/user/balance' => Http::response([
                'is_available' => true,
                'balance_infos' => [
                    ['currency' => 'USD', 'total_balance' => '4.63', 'granted_balance' => '0.00', 'topped_up_balance' => '4.63'],
                ],
            ]),
        ]);
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->postJson('/api/platform/llm-provider-balances/refresh-deepseek')->assertCreated();

        $balance = LlmProviderBalance::first();
        $this->assertSame('deepseek', $balance->provider);
        $this->assertSame('4.6300', $balance->amount);
        $this->assertSame($admin->id, $balance->recorded_by);
        $response->assertJsonPath('llm_provider_balance.provider', 'deepseek');
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer ds-test-key'));
    }

    public function test_refresh_deepseek_fails_cleanly_when_the_account_is_unavailable(): void
    {
        config(['services.deepseek.key' => 'ds-test-key']);
        Http::fake(['api.deepseek.com/user/balance' => Http::response(['is_available' => false, 'balance_infos' => []])]);
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->postJson('/api/platform/llm-provider-balances/refresh-deepseek')->assertStatus(500);

        $this->assertSame(0, LlmProviderBalance::count());
    }

    public function test_refresh_elevenlabs_calls_the_live_api_and_records_the_result(): void
    {
        config(['services.elevenlabs.key' => 'el-test-key']);
        Http::fake([
            'api.elevenlabs.io/v1/user/subscription' => Http::response([
                'tier' => 'starter',
                'character_count' => 12000,
                'character_limit' => 30000,
            ]),
        ]);
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->postJson('/api/platform/llm-provider-balances/refresh-elevenlabs')->assertCreated();

        $balance = LlmProviderBalance::first();
        $this->assertSame('elevenlabs', $balance->provider);
        $this->assertSame('18000.0000', $balance->amount);
        $this->assertSame($admin->id, $balance->recorded_by);
        $response->assertJsonPath('llm_provider_balance.provider', 'elevenlabs');
        Http::assertSent(fn ($request) => $request->hasHeader('xi-api-key', 'el-test-key'));
    }

    public function test_balance_provider_routes_are_not_reachable_by_a_leader(): void
    {
        $organization = Organization::factory()->create();
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);

        $this->actingAs($leader)->getJson('/api/platform/llm-provider-balances')->assertForbidden();
        $this->actingAs($leader)->postJson('/api/platform/llm-provider-balances', ['provider' => 'elevenlabs', 'amount' => 1])->assertForbidden();
        $this->actingAs($leader)->postJson('/api/platform/llm-provider-balances/refresh-elevenlabs')->assertForbidden();
    }
}
