<?php

namespace Tests\Feature;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Services\DeepInfraTranscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * docs/adr.md ADR-063 — the long-recording transcription call. Covers the two
 * ADR-063 changes against the DeepInfra endpoint: (1) the FULL whisper-large-v3
 * model (not the distilled turbo variant, which hallucinated repeated loops on
 * real far-field recordings), and (2) the ADR-040 #14 language hint — sent only
 * when the org has exactly one enabled language. Never a real network call —
 * Http::fake() throughout. The per-chunk call and language resolution are
 * exercised directly via reflection to keep the suite independent of ffmpeg
 * (the chunk-split step is covered separately by live QA against a real file).
 */
class DeepInfraTranscriptionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.deepinfra.key' => 'di-platform-key']);
    }

    private function transcribeChunk(
        DeepInfraTranscriptionService $service,
        string $key,
        ?string $language,
        ?Organization $organization = null
    ): string {
        $chunkPath = tempnam(sys_get_temp_dir(), 'ra-test').'.m4a';
        file_put_contents($chunkPath, 'fake-audio-bytes');

        try {
            $method = new \ReflectionMethod($service, 'transcribeChunk');
            $method->setAccessible(true);

            return $method->invoke($service, $chunkPath, $key, $language, $organization);
        } finally {
            @unlink($chunkPath);
        }
    }

    private function resolveLanguage(DeepInfraTranscriptionService $service, ?Organization $organization): ?string
    {
        $method = new \ReflectionMethod($service, 'resolveLanguage');
        $method->setAccessible(true);

        return $method->invoke($service, $organization);
    }

    public function test_per_chunk_transcription_targets_the_full_whisper_large_v3_model(): void
    {
        // ADR-063 — the distilled turbo variant hallucinated loops on real
        // far-field audio; the full model is the locked endpoint.
        Http::fake(['api.deepinfra.com/*' => Http::response(['text' => 'hello'])]);

        $text = $this->transcribeChunk(app(DeepInfraTranscriptionService::class), 'di-platform-key', null);

        $this->assertSame('hello', $text);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/inference/openai/whisper-large-v3'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'whisper-large-v3-turbo'));
    }

    public function test_language_hint_is_sent_when_the_org_has_exactly_one_enabled_language(): void
    {
        Http::fake(['api.deepinfra.com/*' => Http::response(['text' => 'hello'])]);

        $this->transcribeChunk(app(DeepInfraTranscriptionService::class), 'di-platform-key', 'ms');

        Http::assertSent(function ($request) {
            $body = $request->data();

            foreach ($body as $part) {
                if (($part['name'] ?? null) === 'language') {
                    return ($part['contents'] ?? null) === 'ms';
                }
            }

            return false;
        });
    }

    public function test_no_language_hint_is_sent_when_the_org_has_multiple_languages_enabled(): void
    {
        Http::fake(['api.deepinfra.com/*' => Http::response(['text' => 'hello'])]);

        $this->transcribeChunk(app(DeepInfraTranscriptionService::class), 'di-platform-key', null);

        Http::assertSent(function ($request) {
            foreach ($request->data() as $part) {
                if (($part['name'] ?? null) === 'language') {
                    return false;
                }
            }

            return true;
        });
    }

    public function test_single_enabled_language_resolves_to_an_explicit_hint(): void
    {
        $organization = Organization::factory()->create();
        SystemSetting::factory()->create([
            'organization_id' => $organization->id,
            'enabled_languages' => ['ms'],
        ]);

        $this->assertSame('ms', $this->resolveLanguage(app(DeepInfraTranscriptionService::class), $organization));
    }

    public function test_multiple_enabled_languages_resolve_to_no_hint(): void
    {
        $organization = Organization::factory()->create();
        SystemSetting::factory()->create([
            'organization_id' => $organization->id,
            'enabled_languages' => ['ms', 'en'],
        ]);

        $this->assertNull($this->resolveLanguage(app(DeepInfraTranscriptionService::class), $organization));
    }

    public function test_no_system_setting_resolves_to_no_hint(): void
    {
        $organization = Organization::factory()->create();

        $this->assertNull($this->resolveLanguage(app(DeepInfraTranscriptionService::class), $organization));
    }

    public function test_a_usage_log_row_is_written_when_the_response_reports_a_duration(): void
    {
        // docs/adr.md ADR-069 #4 — `duration`, never DeepInfra's `cost`
        // field (confirmed wrong, ADR-042 #4/ADR-062).
        Http::fake(['api.deepinfra.com/*' => Http::response(['text' => 'hello', 'duration' => 42.4, 'cost' => 999.0])]);
        $organization = Organization::factory()->create();

        $this->transcribeChunk(app(DeepInfraTranscriptionService::class), 'di-platform-key', null, $organization);

        $log = LlmUsageLog::first();
        $this->assertNotNull($log);
        $this->assertSame($organization->id, $log->organization_id);
        $this->assertSame('deepinfra', $log->provider);
        $this->assertSame('whisper-large-v3', $log->model);
        $this->assertSame('transcription_long', $log->purpose);
        $this->assertSame(42, $log->audio_seconds); // rounded, not the bogus `cost` field
        $this->assertNull($log->prompt_tokens);
    }

    public function test_no_usage_log_is_written_when_no_organization_or_duration_is_available(): void
    {
        Http::fake(['api.deepinfra.com/*' => Http::response(['text' => 'hello'])]);

        $this->transcribeChunk(app(DeepInfraTranscriptionService::class), 'di-platform-key', null, null);

        $this->assertSame(0, LlmUsageLog::count());
    }

    public function test_byok_org_still_uses_its_own_key_with_the_language_hint(): void
    {
        Http::fake(['api.deepinfra.com/*' => Http::response(['text' => 'hello'])]);
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_deepinfra_api_key_encrypted' => 'di-org-own-key',
        ]);

        $text = $this->transcribeChunk(app(DeepInfraTranscriptionService::class), 'di-org-own-key', 'ms');

        $this->assertSame('hello', $text);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer di-org-own-key'));
        Http::assertSent(function ($request) {
            foreach ($request->data() as $part) {
                if (($part['name'] ?? null) === 'language') {
                    return ($part['contents'] ?? null) === 'ms';
                }
            }

            return false;
        });
    }
}
