<?php

namespace Tests\Unit;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Security Slice 6 LOW fix (docs/progress.md): Organization::$hidden was
 * previously the sole defense against a real bug caught during ADR-035
 * slice 3 (see the docblock above Organization::$hidden) — encrypted casts
 * decrypt on serialization too, so GET /api/me sent plaintext BYOK keys to
 * every authenticated user's browser until $hidden was added. No regression
 * test existed for that fact; this locks it in.
 */
class OrganizationSerializationTest extends TestCase
{
    use RefreshDatabase;

    public function test_byok_keys_never_appear_in_array_or_json_serialization(): void
    {
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepseek_api_key_encrypted' => 'sk-deepseek-secret',
            'byok_openai_api_key_encrypted' => 'sk-openai-secret',
            'byok_groq_api_key_encrypted' => 'gsk-groq-secret',
            'byok_deepinfra_api_key_encrypted' => 'di-deepinfra-secret',
        ]);

        $array = $organization->toArray();
        $json = $organization->toJson();

        $this->assertArrayNotHasKey('byok_deepseek_api_key_encrypted', $array);
        $this->assertArrayNotHasKey('byok_openai_api_key_encrypted', $array);
        $this->assertArrayNotHasKey('byok_groq_api_key_encrypted', $array);
        $this->assertArrayNotHasKey('byok_deepinfra_api_key_encrypted', $array);
        $this->assertStringNotContainsString('sk-deepseek-secret', $json);
        $this->assertStringNotContainsString('sk-openai-secret', $json);
        $this->assertStringNotContainsString('gsk-groq-secret', $json);
        $this->assertStringNotContainsString('di-deepinfra-secret', $json);

        // $hidden only affects serialization (per the model's own docblock)
        // — direct attribute access must still work, since
        // LlmCredentialsController relies on exactly that.
        $this->assertSame('sk-deepseek-secret', $organization->byok_deepseek_api_key_encrypted);
        $this->assertSame('sk-openai-secret', $organization->byok_openai_api_key_encrypted);
        $this->assertSame('gsk-groq-secret', $organization->byok_groq_api_key_encrypted);
        $this->assertSame('di-deepinfra-secret', $organization->byok_deepinfra_api_key_encrypted);
    }
}
