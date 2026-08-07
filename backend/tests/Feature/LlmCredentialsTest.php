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
 */
class LlmCredentialsTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    public function test_platform_mode_returns_no_keys(): void
    {
        $organization = Organization::factory()->create(['llm_mode' => 'platform']);

        $this->actingAs($this->agent($organization))
            ->getJson('/api/llm-credentials')
            ->assertOk()
            ->assertJson(['llm_mode' => 'platform', 'deepseek_api_key' => null, 'openai_api_key' => null]);
    }

    public function test_byok_mode_returns_both_decrypted_keys(): void
    {
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepseek_api_key_encrypted' => 'sk-deepseek-real',
            'byok_openai_api_key_encrypted' => 'sk-openai-real',
        ]);

        $this->actingAs($this->agent($organization))
            ->getJson('/api/llm-credentials')
            ->assertOk()
            ->assertJson([
                'llm_mode' => 'byok',
                'deepseek_api_key' => 'sk-deepseek-real',
                'openai_api_key' => 'sk-openai-real',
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

        $this->actingAs($leader)->getJson('/api/llm-credentials')->assertOk();
    }
}
