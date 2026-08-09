<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Slice 0 (docs/adr.md ADR-035, build order) — the schema pieces locked
 * during the Phase 8 grilling session: organizations.llm_mode + 2 BYOK
 * encrypted keys, 3 new system_settings fields, conversations.mode, and
 * knowledge_versions.source_conversation_id. Settings/BYOK-routing/
 * Knowledge-Builder/Audit-log *behavior* is later slices — this only
 * covers defaults, mass-assignment, org-isolation, and the nullOnDelete
 * relationship. (Announcements was built in this same session's slice 3,
 * then removed at the founder's request — see progress.md's slice 3 note.)
 */
class Phase8SchemaTest extends TestCase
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

    public function test_new_organization_defaults_to_platform_llm_mode_with_no_byok_keys(): void
    {
        $organization = Organization::factory()->create()->fresh();

        $this->assertSame('platform', $organization->llm_mode);
        $this->assertNull($organization->byok_deepseek_api_key_encrypted);
        $this->assertNull($organization->byok_openai_api_key_encrypted);
        $this->assertNull($organization->byok_groq_api_key_encrypted);
        $this->assertNull($organization->byok_deepinfra_api_key_encrypted);
    }

    public function test_byok_keys_are_encrypted_at_rest_and_transparently_decrypted_via_the_model(): void
    {
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepseek_api_key_encrypted' => 'sk-deepseek-real-secret',
            'byok_openai_api_key_encrypted' => 'sk-openai-real-secret',
        ]);

        $this->assertSame('sk-deepseek-real-secret', $organization->fresh()->byok_deepseek_api_key_encrypted);
        $this->assertSame('sk-openai-real-secret', $organization->fresh()->byok_openai_api_key_encrypted);

        // The raw DB row must never hold the plaintext key.
        $raw = DB::table('organizations')->where('id', $organization->id)->first();
        $this->assertStringNotContainsString('sk-deepseek-real-secret', $raw->byok_deepseek_api_key_encrypted);
        $this->assertStringNotContainsString('sk-openai-real-secret', $raw->byok_openai_api_key_encrypted);
    }

    public function test_system_settings_new_fields_default_null(): void
    {
        $organization = Organization::factory()->create();
        $settings = SystemSetting::factory()->create(['organization_id' => $organization->id]);

        $this->assertNull($settings->welcome_message);
        $this->assertNull($settings->fallback_message);
        $this->assertNull($settings->enabled_languages);
    }

    public function test_system_settings_new_fields_are_mass_assignable(): void
    {
        $organization = Organization::factory()->create();
        $settings = SystemSetting::factory()->create([
            'organization_id' => $organization->id,
            'welcome_message' => 'Selamat datang!',
            'fallback_message' => 'Soalan ini di luar pengetahuan kami buat masa ini.',
            'enabled_languages' => ['ms', 'en'],
        ]);

        $settings->refresh();

        $this->assertSame('Selamat datang!', $settings->welcome_message);
        $this->assertSame('Soalan ini di luar pengetahuan kami buat masa ini.', $settings->fallback_message);
        $this->assertSame(['ms', 'en'], $settings->enabled_languages);
    }

    public function test_conversation_mode_defaults_to_knowledge_assistant(): void
    {
        $organization = Organization::factory()->create();
        $conversation = Conversation::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $this->agent($organization)->id,
        ])->fresh();

        $this->assertSame('knowledge_assistant', $conversation->mode);
    }

    public function test_conversation_mode_accepts_knowledge_builder(): void
    {
        $organization = Organization::factory()->create();
        $conversation = Conversation::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $this->agent($organization)->id,
            'mode' => 'knowledge_builder',
        ]);

        $this->assertSame('knowledge_builder', $conversation->fresh()->mode);
    }

    public function test_knowledge_version_source_conversation_id_defaults_null(): void
    {
        $version = KnowledgeVersion::factory()->create();

        $this->assertNull($version->fresh()->source_conversation_id);
    }

    public function test_deleting_source_conversation_nulls_out_knowledge_version_link_not_the_version(): void
    {
        $organization = Organization::factory()->create();
        $conversation = Conversation::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $this->agent($organization)->id,
            'mode' => 'knowledge_builder',
        ]);
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'source_conversation_id' => $conversation->id,
        ]);

        $conversation->delete();

        $survivingVersion = KnowledgeVersion::find($version->id);
        $this->assertNotNull($survivingVersion);
        $this->assertNull($survivingVersion->source_conversation_id);
    }
}
