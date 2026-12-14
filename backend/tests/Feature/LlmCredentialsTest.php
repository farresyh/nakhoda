<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 2 (docs/adr.md ADR-035, build order) — GET /api/llm-credentials.
 * Agent+leader accessible (both roles trigger completion calls); never
 * returns a key at all in platform mode, always both once byok.
 *
 * Security Slice 6 MEDIUM fix (docs/progress.md): route now also requires
 * the 'internal' middleware's X-Internal-Api-Secret header, since a valid
 * Sanctum session alone was previously enough for any authenticated user's
 * own browser to read their org's plaintext BYOK key directly.
 */
class LlmCredentialsTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-internal-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['internal.api_secret' => self::SECRET]);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    public function test_leader_tools_reuse_the_same_funding_decision_with_the_existing_leader_policy(): void
    {
        $org = Organization::factory()->create(['llm_mode' => 'platform']);
        $agent = $this->agent($org);
        $headers = ['X-Internal-Api-Secret' => self::SECRET];
        $this->actingAs($agent)->getJson('/api/llm-credentials', $headers)->assertOk();
        $this->getJson('/api/leader/llm-credentials', $headers)->assertForbidden();
        $leader = User::factory()->create(['organization_id' => $org->id, 'role' => 'leader', 'status' => 'active']);
        $memberDecision = $this->actingAs($leader)->getJson('/api/llm-credentials', $headers)->assertOk();
        $leaderDecision = $this->getJson('/api/leader/llm-credentials', $headers)->assertOk();
        $this->assertSame($memberDecision->json(), $leaderDecision->json());
        $this->assertStringContainsString('no-store', $leaderDecision->headers->get('Cache-Control'));
        $this->getJson('/api/leader/llm-credentials')->assertForbidden();
    }

    public function test_platform_mode_returns_no_keys(): void
    {
        $organization = Organization::factory()->create(['llm_mode' => 'platform']);

        $this->actingAs($this->agent($organization))
            ->getJson('/api/llm-credentials', ['X-Internal-Api-Secret' => self::SECRET])
            ->assertOk()
            ->assertJson([
                'llm_mode' => 'platform',
                'deepseek_api_key' => null,
                'openai_api_key' => null,
                'groq_api_key' => null,
                'deepinfra_api_key' => null,
            ]);
    }

    public function test_byok_mode_returns_all_decrypted_keys(): void
    {
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepseek_api_key_encrypted' => 'sk-deepseek-real',
            'byok_openai_api_key_encrypted' => 'sk-openai-real',
            'byok_deepinfra_api_key_encrypted' => 'di-deepinfra-real',
        ]);

        $this->actingAs($this->agent($organization))
            ->getJson('/api/llm-credentials', ['X-Internal-Api-Secret' => self::SECRET])
            ->assertOk()
            ->assertJson([
                'llm_mode' => 'byok',
                'deepseek_api_key' => 'sk-deepseek-real',
                'openai_api_key' => 'sk-openai-real',
                'deepinfra_api_key' => 'di-deepinfra-real',
            ]);
    }

    public function test_leader_can_also_read_credentials(): void
    {
        $organization = Organization::factory()->create(['llm_mode' => 'platform']);
        $leader = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);

        $this->actingAs($leader)
            ->getJson('/api/llm-credentials', ['X-Internal-Api-Secret' => self::SECRET])
            ->assertOk();
    }

    public function test_authenticated_browser_request_without_internal_secret_is_rejected(): void
    {
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepseek_api_key_encrypted' => 'sk-deepseek-real',
            'byok_openai_api_key_encrypted' => 'sk-openai-real',
        ]);

        $this->actingAs($this->agent($organization))
            ->getJson('/api/llm-credentials')
            ->assertForbidden();
    }

    public function test_authenticated_browser_request_with_wrong_internal_secret_is_rejected(): void
    {
        $organization = Organization::factory()->create(['llm_mode' => 'platform']);

        $this->actingAs($this->agent($organization))
            ->getJson('/api/llm-credentials', ['X-Internal-Api-Secret' => 'wrong-secret'])
            ->assertForbidden();
    }
}
