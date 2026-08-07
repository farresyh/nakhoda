<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Services\OpenAiEmbeddingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Slice 2 (docs/adr.md ADR-035, build order) — OpenAiEmbeddingService's new
 * org-aware key resolution. Never a real network call — Http::fake()
 * throughout, same pattern KnowledgeChunkingServiceTest already established.
 */
class OpenAiEmbeddingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_mode_uses_the_configured_platform_key(): void
    {
        config(['services.openai.key' => 'sk-platform-key']);
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['embedding' => [0.1, 0.2]]]])]);

        $organization = Organization::factory()->create(['llm_mode' => 'platform']);

        app(OpenAiEmbeddingService::class)->embed('hello', $organization);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer sk-platform-key'));
    }

    public function test_byok_mode_uses_the_organizations_own_openai_key(): void
    {
        config(['services.openai.key' => 'sk-platform-key']);
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['embedding' => [0.1, 0.2]]]])]);

        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_openai_api_key_encrypted' => 'sk-org-own-key',
        ]);

        app(OpenAiEmbeddingService::class)->embed('hello', $organization);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer sk-org-own-key'));
    }

    public function test_no_organization_argument_falls_back_to_the_platform_key(): void
    {
        config(['services.openai.key' => 'sk-platform-key']);
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['embedding' => [0.1, 0.2]]]])]);

        app(OpenAiEmbeddingService::class)->embed('hello');

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer sk-platform-key'));
    }
}
