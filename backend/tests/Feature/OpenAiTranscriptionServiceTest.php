<?php

namespace Tests\Feature;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Services\OpenAiTranscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * docs/adr.md ADR-084 — the long-recording transcription call, swapped from
 * DeepInfra whisper to OpenAI gpt-transcribe. Covers: (1) the gpt-transcribe
 * model against OpenAI's /v1/audio/transcriptions endpoint, (2) the
 * `languages[]` list hint — every enabled language, not just the
 * exactly-one case (supersedes ADR-062 #2), (3) usage logged from
 * `usage.seconds`, never a self-reported cost field. Never a real network
 * call — Http::fake() throughout. The per-chunk call and language resolution
 * are exercised directly via reflection to keep the suite independent of
 * ffmpeg (the chunk-split step is covered by live QA against a real file).
 */
class OpenAiTranscriptionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openai.transcribe_key' => 'oai-platform-key']);
    }

    /**
     * @param  array<int, string>  $languages
     */
    private function transcribeChunk(
        OpenAiTranscriptionService $service,
        string $key,
        array $languages,
        ?Organization $organization = null
    ): string {
        $chunkPath = tempnam(sys_get_temp_dir(), 'ra-test').'.mp3';
        file_put_contents($chunkPath, 'fake-audio-bytes');

        try {
            $method = new \ReflectionMethod($service, 'transcribeChunk');
            $method->setAccessible(true);

            return $method->invoke($service, $chunkPath, $key, $languages, $organization);
        } finally {
            @unlink($chunkPath);
        }
    }

    /**
     * @return array<int, string>
     */
    private function resolveLanguages(OpenAiTranscriptionService $service, ?Organization $organization): array
    {
        $method = new \ReflectionMethod($service, 'resolveLanguages');
        $method->setAccessible(true);

        return $method->invoke($service, $organization);
    }

    /**
     * @return list<string>
     */
    private function partContents(Request $request, string $name): array
    {
        $found = [];
        foreach ($request->data() as $part) {
            if (($part['name'] ?? null) === $name) {
                $found[] = $part['contents'] ?? null;
            }
        }

        return $found;
    }

    public function test_per_chunk_transcription_targets_gpt_transcribe_on_the_openai_endpoint(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['text' => 'hello'])]);

        $text = $this->transcribeChunk(app(OpenAiTranscriptionService::class), 'oai-platform-key', []);

        $this->assertSame('hello', $text);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.openai.com/v1/audio/transcriptions')
                && $this->partContents($request, 'model') === ['gpt-transcribe'];
        });
    }

    public function test_every_enabled_language_is_sent_as_a_repeated_languages_hint(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['text' => 'hello'])]);

        $this->transcribeChunk(app(OpenAiTranscriptionService::class), 'oai-platform-key', ['ms', 'en']);

        Http::assertSent(fn ($request) => $this->partContents($request, 'languages[]') === ['ms', 'en']);
    }

    public function test_no_language_hint_is_sent_when_none_are_enabled(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['text' => 'hello'])]);

        $this->transcribeChunk(app(OpenAiTranscriptionService::class), 'oai-platform-key', []);

        Http::assertSent(fn ($request) => $this->partContents($request, 'languages[]') === []);
    }

    public function test_resolve_languages_returns_all_enabled_languages_in_order(): void
    {
        $organization = Organization::factory()->create();
        SystemSetting::factory()->create([
            'organization_id' => $organization->id,
            'enabled_languages' => ['ms', 'en'],
        ]);

        $this->assertSame(
            ['ms', 'en'],
            $this->resolveLanguages(app(OpenAiTranscriptionService::class), $organization)
        );
    }

    public function test_resolve_languages_returns_a_single_enabled_language(): void
    {
        $organization = Organization::factory()->create();
        SystemSetting::factory()->create([
            'organization_id' => $organization->id,
            'enabled_languages' => ['ms'],
        ]);

        $this->assertSame(
            ['ms'],
            $this->resolveLanguages(app(OpenAiTranscriptionService::class), $organization)
        );
    }

    public function test_resolve_languages_is_empty_with_no_system_setting(): void
    {
        $organization = Organization::factory()->create();

        $this->assertSame([], $this->resolveLanguages(app(OpenAiTranscriptionService::class), $organization));
    }

    public function test_a_usage_log_row_is_written_from_usage_seconds(): void
    {
        // docs/adr.md ADR-069 #4 — OpenAI's own reported audio length, never a
        // self-reported cost field (the DeepInfra `cost` incident, ADR-042 #4).
        Http::fake(['api.openai.com/*' => Http::response([
            'text' => 'hello',
            'usage' => ['type' => 'duration', 'seconds' => 42.4],
        ])]);
        $organization = Organization::factory()->create();

        $this->transcribeChunk(app(OpenAiTranscriptionService::class), 'oai-platform-key', [], $organization);

        $log = LlmUsageLog::first();
        $this->assertNotNull($log);
        $this->assertSame($organization->id, $log->organization_id);
        $this->assertSame('openai', $log->provider);
        $this->assertSame('gpt-transcribe', $log->model);
        $this->assertSame('transcription_long', $log->purpose);
        $this->assertSame(42, $log->audio_seconds);
        $this->assertNull($log->prompt_tokens);
    }

    public function test_no_usage_log_is_written_without_an_organization_or_a_duration(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['text' => 'hello'])]);

        $this->transcribeChunk(app(OpenAiTranscriptionService::class), 'oai-platform-key', [], null);
        $this->assertSame(0, LlmUsageLog::count());

        $organization = Organization::factory()->create();
        // Token-billed response (no `usage.seconds`) — row is skipped, not guessed.
        Http::fake(['api.openai.com/*' => Http::response([
            'text' => 'hello',
            'usage' => ['type' => 'tokens', 'input_tokens' => 100, 'output_tokens' => 10],
        ])]);
        $this->transcribeChunk(app(OpenAiTranscriptionService::class), 'oai-platform-key', [], $organization);
        $this->assertSame(0, LlmUsageLog::count());
    }

    public function test_byok_org_uses_its_own_openai_key(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['text' => 'hello'])]);
        $organization = Organization::factory()->create([
            'llm_mode' => 'byok',
            'byok_openai_api_key_encrypted' => 'oai-org-own-key',
        ]);

        // resolveKey() reads the BYOK column; transcribeChunk() is handed the
        // resolved key, so assert the wiring end-to-end via the parent method.
        $method = new \ReflectionMethod(OpenAiTranscriptionService::class, 'resolveKey');
        $method->setAccessible(true);
        $this->assertSame('oai-org-own-key', $method->invoke(app(OpenAiTranscriptionService::class), $organization));

        $this->transcribeChunk(app(OpenAiTranscriptionService::class), 'oai-org-own-key', ['ms'], $organization);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer oai-org-own-key'));
    }
}
