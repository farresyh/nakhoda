<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemSetting;
use App\Services\ElevenLabsTranscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * docs/adr.md ADR-086 — ElevenLabs Scribe v2 transcription.
 * docs/adr.md ADR-101 — the speaker role comes from the provider, not from the
 * position of the speaker id, and the call carries the language and keyterm hints.
 */
class ElevenLabsTranscriptionServiceTest extends TestCase
{
    use RefreshDatabase;

    private ?string $sentBody = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.elevenlabs.key' => 'test-elevenlabs-key']);
    }

    private function transcribeRecording(
        ElevenLabsTranscriptionService $service,
        string $key,
        ?Organization $organization = null
    ): string {
        $preparedPath = tempnam(sys_get_temp_dir(), 'el-test').'.mp3';
        file_put_contents($preparedPath, 'fake-audio-bytes');

        try {
            $method = new \ReflectionMethod($service, 'transcribeRecording');
            $method->setAccessible(true);

            return $method->invoke($service, $preparedPath, $key, $organization);
        } finally {
            @unlink($preparedPath);
        }
    }

    /**
     * Captures the request body while the uploaded file handle is still open: the
     * service closes it once the response arrives, and a multipart body cannot be
     * re-read after that.
     *
     * @param  array<int, array{text: string, speaker_id: string}>  $words
     */
    private function fakeResponse(array $words, string $text = '', float $duration = 45.2): void
    {
        Http::fake([
            'api.elevenlabs.io/v1/speech-to-text' => function (Request $request) use ($words, $text, $duration) {
                $this->sentBody = $request->body();

                return Http::response([
                    'text' => $text,
                    'audio_duration_secs' => $duration,
                    'words' => $words,
                ]);
            },
        ]);
    }

    public function test_the_request_carries_the_role_language_and_keyterm_contract(): void
    {
        $this->fakeResponse([
            ['text' => 'Salam', 'speaker_id' => 'agent'],
            ['text' => 'tuan', 'speaker_id' => 'agent'],
        ], 'Salam tuan');

        $service = new ElevenLabsTranscriptionService;
        $this->transcribeRecording($service, 'test-elevenlabs-key');

        $body = (string) $this->sentBody;

        Http::assertSent(function (Request $request) use ($body) {
            return $request->url() === 'https://api.elevenlabs.io/v1/speech-to-text'
                && $request->hasHeader('xi-api-key', 'test-elevenlabs-key')
                && str_contains($body, 'name="model_id"')
                && str_contains($body, 'scribe_v2')
                && str_contains($body, 'name="diarize"')
                && str_contains($body, 'name="tag_audio_events"')
                && str_contains($body, 'name="detect_speaker_roles"')
                && (bool) preg_match('/name="language_code".*?\r?\n\r?\nms\r?\n/s', $body)
                && str_contains($body, 'name="keyterms"')
                && str_contains($body, 'hibah');
        });
    }

    public function test_a_customer_who_speaks_first_is_still_labelled_as_the_client(): void
    {
        // ADR-101: the old rule "speaker_0 is the agent" inverted a whole segment
        // whenever the client opened the conversation.
        $this->fakeResponse([
            ['text' => 'Anak', 'speaker_id' => 'customer'],
            ['text' => 'saya', 'speaker_id' => 'customer'],
            ['text' => 'masih', 'speaker_id' => 'customer'],
            ['text' => 'sekolah.', 'speaker_id' => 'customer'],
            ['text' => 'Oh', 'speaker_id' => 'agent'],
            ['text' => 'bagus', 'speaker_id' => 'agent'],
            ['text' => 'tu.', 'speaker_id' => 'agent'],
        ], 'Anak saya masih sekolah. Oh bagus tu.');

        $service = new ElevenLabsTranscriptionService;
        $result = $this->transcribeRecording($service, 'test-elevenlabs-key');

        $this->assertSame("[Klien]: Anak saya masih sekolah.\n\n[Ejen]: Oh bagus tu.", $result);
    }

    public function test_agent_and_customer_turns_are_formatted_in_order(): void
    {
        $this->fakeResponse([
            ['text' => 'Salam', 'speaker_id' => 'agent'],
            ['text' => 'tuan.', 'speaker_id' => 'agent'],
            ['text' => 'Ya', 'speaker_id' => 'customer'],
            ['text' => 'saya', 'speaker_id' => 'customer'],
            ['text' => 'nak', 'speaker_id' => 'customer'],
            ['text' => 'tanya.', 'speaker_id' => 'customer'],
        ], 'Salam tuan. Ya saya nak tanya.');

        $service = new ElevenLabsTranscriptionService;
        $result = $this->transcribeRecording($service, 'test-elevenlabs-key');

        $this->assertStringContainsString('[Ejen]: Salam tuan.', $result);
        $this->assertStringContainsString('[Klien]: Ya saya nak tanya.', $result);
    }

    public function test_a_response_without_role_labels_fails_closed(): void
    {
        // A guessed transcript must never be coached as if it were verified.
        $this->fakeResponse([
            ['text' => 'Salam', 'speaker_id' => 'speaker_0'],
            ['text' => 'tuan.', 'speaker_id' => 'speaker_1'],
        ], 'Salam tuan.');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no agent/customer speaker roles');

        $this->transcribeRecording(new ElevenLabsTranscriptionService, 'test-elevenlabs-key');
    }

    public function test_the_organization_language_wins_over_the_default(): void
    {
        $organization = Organization::factory()->create();
        SystemSetting::create([
            'organization_id' => $organization->id,
            'enabled_languages' => ['en'],
        ]);

        $this->fakeResponse([
            ['text' => 'Hello', 'speaker_id' => 'agent'],
        ], 'Hello');

        $service = new ElevenLabsTranscriptionService;
        $this->transcribeRecording($service, 'test-elevenlabs-key', $organization->fresh());

        $body = (string) $this->sentBody;
        $this->assertStringContainsString('name="language_code"', $body);
        $this->assertMatchesRegularExpression('/name="language_code".*?\r?\n\r?\nen\r?\n/s', $body);
    }

    public function test_audio_duration_is_logged_to_llm_usage_logs(): void
    {
        $organization = Organization::factory()->create();

        $this->fakeResponse([
            ['text' => 'Test', 'speaker_id' => 'agent'],
        ], 'Test audio', 125.7);

        $service = new ElevenLabsTranscriptionService;
        $this->transcribeRecording($service, 'test-elevenlabs-key', $organization);

        $this->assertDatabaseHas('llm_usage_logs', [
            'organization_id' => $organization->id,
            'provider' => 'elevenlabs',
            'model' => 'scribe_v2',
            'purpose' => 'transcription_long',
            'audio_seconds' => 126,
        ]);
    }
}
