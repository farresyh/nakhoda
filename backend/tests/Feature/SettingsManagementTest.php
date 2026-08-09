<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 1 (docs/adr.md ADR-035, build order) — leader-only Settings
 * read/write, including the BYOK toggle's fail-closed validation (#1) and
 * write-only key handling (never echoed back). Real per-request key
 * *routing* is slice 2, not tested here — this only covers the
 * organizations/system_settings column state Settings writes.
 */
class SettingsManagementTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    public function test_agent_is_forbidden_from_leader_settings(): void
    {
        $organization = Organization::factory()->create();

        $this->actingAs($this->agent($organization))
            ->getJson('/api/leader/settings')
            ->assertForbidden();
    }

    public function test_leader_can_read_settings_with_no_byok_keys_configured(): void
    {
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->leader($organization))
            ->getJson('/api/leader/settings')
            ->assertOk();

        $response->assertJson([
            'organization' => [
                'display_name' => $organization->display_name,
                'llm_mode' => 'platform',
                'byok_deepseek_key_configured' => false,
                'byok_openai_key_configured' => false,
                'byok_deepinfra_key_configured' => false,
            ],
        ]);
    }

    public function test_leader_can_update_display_name_and_welcome_fallback_messages(): void
    {
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->leader($organization))
            ->putJson('/api/leader/settings', [
                'display_name' => 'Agensi Baharu Sdn Bhd',
                'welcome_message' => 'Selamat kembali!',
                'fallback_message' => 'Maaf, kami tiada maklumat ini buat masa ini.',
                'enabled_languages' => ['ms', 'en'],
            ])
            ->assertOk();

        $response->assertJson([
            'organization' => ['display_name' => 'Agensi Baharu Sdn Bhd'],
            'system_settings' => [
                'welcome_message' => 'Selamat kembali!',
                'fallback_message' => 'Maaf, kami tiada maklumat ini buat masa ini.',
                'enabled_languages' => ['ms', 'en'],
            ],
        ]);

        $this->assertSame('Agensi Baharu Sdn Bhd', $organization->fresh()->display_name);
    }

    public function test_enabling_byok_without_all_three_keys_is_rejected(): void
    {
        $organization = Organization::factory()->create();

        $this->actingAs($this->leader($organization))
            ->putJson('/api/leader/settings', ['llm_mode' => 'byok'])
            ->assertStatus(422);

        $this->assertSame('platform', $organization->fresh()->llm_mode);
    }

    public function test_enabling_byok_with_deepseek_and_openai_but_no_deepinfra_key_is_rejected(): void
    {
        // docs/adr.md ADR-040 #13 (provider swapped to DeepInfra per
        // ADR-042) — the transcription provider key joined the same
        // fail-closed check; two keys used to be enough, now all three are
        // required together.
        $organization = Organization::factory()->create();

        $this->actingAs($this->leader($organization))
            ->putJson('/api/leader/settings', [
                'llm_mode' => 'byok',
                'byok_deepseek_api_key' => 'sk-deepseek-real-secret',
                'byok_openai_api_key' => 'sk-openai-real-secret',
            ])
            ->assertStatus(422);

        $this->assertSame('platform', $organization->fresh()->llm_mode);
    }

    public function test_enabling_byok_with_all_three_keys_in_the_same_request_succeeds_and_never_echoes_the_raw_key(): void
    {
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->leader($organization))
            ->putJson('/api/leader/settings', [
                'llm_mode' => 'byok',
                'byok_deepseek_api_key' => 'sk-deepseek-real-secret',
                'byok_openai_api_key' => 'sk-openai-real-secret',
                'byok_deepinfra_api_key' => 'di-deepinfra-real-secret',
            ])
            ->assertOk();

        $response->assertJson([
            'organization' => [
                'llm_mode' => 'byok',
                'byok_deepseek_key_configured' => true,
                'byok_openai_key_configured' => true,
                'byok_deepinfra_key_configured' => true,
            ],
        ]);
        $response->assertDontSee('sk-deepseek-real-secret', false);
        $response->assertDontSee('sk-openai-real-secret', false);
        $response->assertDontSee('di-deepinfra-real-secret', false);

        $organization->refresh();
        $this->assertSame('sk-deepseek-real-secret', $organization->byok_deepseek_api_key_encrypted);
        $this->assertSame('sk-openai-real-secret', $organization->byok_openai_api_key_encrypted);
        $this->assertSame('di-deepinfra-real-secret', $organization->byok_deepinfra_api_key_encrypted);
    }

    public function test_omitting_a_key_field_on_a_later_update_leaves_the_stored_key_untouched(): void
    {
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepseek_api_key_encrypted' => 'sk-deepseek-existing',
            'byok_openai_api_key_encrypted' => 'sk-openai-existing',
            'byok_deepinfra_api_key_encrypted' => 'di-deepinfra-existing',
        ]);

        $this->actingAs($this->leader($organization))
            ->putJson('/api/leader/settings', ['display_name' => 'Renamed Co'])
            ->assertOk()
            ->assertJson(['organization' => [
                'byok_deepseek_key_configured' => true,
                'byok_openai_key_configured' => true,
                'byok_deepinfra_key_configured' => true,
            ]]);

        $organization->refresh();
        $this->assertSame('sk-deepseek-existing', $organization->byok_deepseek_api_key_encrypted);
        $this->assertSame('sk-openai-existing', $organization->byok_openai_api_key_encrypted);
        $this->assertSame('di-deepinfra-existing', $organization->byok_deepinfra_api_key_encrypted);
    }

    public function test_clearing_a_key_while_still_in_byok_mode_is_rejected(): void
    {
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepseek_api_key_encrypted' => 'sk-deepseek-existing',
            'byok_openai_api_key_encrypted' => 'sk-openai-existing',
            'byok_deepinfra_api_key_encrypted' => 'di-deepinfra-existing',
        ]);

        $this->actingAs($this->leader($organization))
            ->putJson('/api/leader/settings', ['byok_openai_api_key' => null])
            ->assertStatus(422);

        $this->assertSame('sk-openai-existing', $organization->fresh()->byok_openai_api_key_encrypted);
    }

    public function test_clearing_a_key_while_switching_back_to_platform_mode_is_allowed(): void
    {
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepseek_api_key_encrypted' => 'sk-deepseek-existing',
            'byok_openai_api_key_encrypted' => 'sk-openai-existing',
            'byok_deepinfra_api_key_encrypted' => 'di-deepinfra-existing',
        ]);

        $this->actingAs($this->leader($organization))
            ->putJson('/api/leader/settings', ['llm_mode' => 'platform', 'byok_openai_api_key' => null])
            ->assertOk()
            ->assertJson(['organization' => [
                'llm_mode' => 'platform',
                'byok_openai_key_configured' => false,
            ]]);

        $this->assertNull($organization->fresh()->byok_openai_api_key_encrypted);
    }

    public function test_byok_keys_never_leak_through_any_organization_serialization(): void
    {
        // Real bug caught via browser verification, not by inspection —
        // GET /api/me's $request->user()->load('organization') was sending
        // the DECRYPTED plaintext keys to every session, agent or leader,
        // before Organization gained $hidden for these two columns.
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepseek_api_key_encrypted' => 'sk-deepseek-must-never-leak',
            'byok_openai_api_key_encrypted' => 'sk-openai-must-never-leak',
        ]);
        $agent = $this->agent($organization);

        $response = $this->actingAs($agent)->getJson('/api/me')->assertOk();

        $response->assertDontSee('sk-deepseek-must-never-leak', false);
        $response->assertDontSee('sk-openai-must-never-leak', false);
        $this->assertArrayNotHasKey('byok_deepseek_api_key_encrypted', $response->json('user.organization'));
        $this->assertArrayNotHasKey('byok_openai_api_key_encrypted', $response->json('user.organization'));
    }

    public function test_agent_facing_system_settings_endpoint_reflects_welcome_and_fallback_message(): void
    {
        $organization = Organization::factory()->create();
        SystemSetting::factory()->create([
            'organization_id' => $organization->id,
            'welcome_message' => 'Selamat datang, ejen!',
            'fallback_message' => 'Kami akan semak soalan ini.',
        ]);

        $this->actingAs($this->agent($organization))
            ->getJson('/api/system-settings')
            ->assertOk()
            ->assertJson([
                'welcome_message' => 'Selamat datang, ejen!',
                'fallback_message' => 'Kami akan semak soalan ini.',
            ]);
    }
}
