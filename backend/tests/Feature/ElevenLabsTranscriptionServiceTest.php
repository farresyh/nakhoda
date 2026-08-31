<?php

namespace Tests\Feature;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use App\Services\ElevenLabsTranscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * docs/adr.md ADR-086 — ElevenLabs Scribe v2 transcription with speaker diarization.
 */
class ElevenLabsTranscriptionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.elevenlabs.key' => 'test-elevenlabs-key']);
    }

    private function transcribeChunk(
        ElevenLabsTranscriptionService $service,
        string $key,
        ?Organization $organization = null
    ): string {
        $chunkPath = tempnam(sys_get_temp_dir(), 'el-test').'.mp3';
        file_put_contents($chunkPath, 'fake-audio-bytes');

        try {
            $method = new \ReflectionMethod($service, 'transcribeChunk');
            $method->setAccessible(true);

            return $method->invoke($service, $chunkPath, $key, $organization);
        } finally {
            @unlink($chunkPath);
        }
    }

    public function test_transcribe_chunk_hits_elevenlabs_endpoint_with_scribe_v2_and_diarization(): void
    {
        Http::fake([
            'api.elevenlabs.io/v1/speech-to-text' => Http::response([
                'text' => 'Salam tuan ada apa-apa yang saya boleh bantu',
                'audio_duration_secs' => 45.2,
                'words' => [
                    ['text' => 'Salam', 'speaker_id' => 'speaker_0'],
                    ['text' => 'tuan', 'speaker_id' => 'speaker_0'],
                    ['text' => 'ada', 'speaker_id' => 'speaker_0'],
                    ['text' => 'apa-apa', 'speaker_id' => 'speaker_0'],
                    ['text' => 'yang', 'speaker_id' => 'speaker_0'],
                    ['text' => 'saya', 'speaker_id' => 'speaker_0'],
                    ['text' => 'boleh', 'speaker_id' => 'speaker_0'],
                    ['text' => 'bantu', 'speaker_id' => 'speaker_0'],
                ],
            ]),
        ]);

        $service = new ElevenLabsTranscriptionService;
        $result = $this->transcribeChunk($service, 'test-elevenlabs-key');

        $this->assertStringContainsString('[Ejen]: Salam tuan ada apa-apa yang saya boleh bantu', $result);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.elevenlabs.io/v1/speech-to-text'
                && $request->hasHeader('xi-api-key', 'test-elevenlabs-key');
        });
    }

    public function test_transcribe_chunk_formats_dialogue_between_speakers(): void
    {
        Http::fake([
            'api.elevenlabs.io/v1/speech-to-text' => Http::response([
                'text' => 'Salam tuan. Ya saya nak tanya pasal pelan takaful.',
                'audio_duration_secs' => 30.0,
                'words' => [
                    ['text' => 'Salam', 'speaker_id' => 'speaker_0'],
                    ['text' => 'tuan.', 'speaker_id' => 'speaker_0'],
                    ['text' => 'Ya', 'speaker_id' => 'speaker_1'],
                    ['text' => 'saya', 'speaker_id' => 'speaker_1'],
                    ['text' => 'nak', 'speaker_id' => 'speaker_1'],
                    ['text' => 'tanya', 'speaker_id' => 'speaker_1'],
                    ['text' => 'pasal', 'speaker_id' => 'speaker_1'],
                    ['text' => 'pelan', 'speaker_id' => 'speaker_1'],
                    ['text' => 'takaful.', 'speaker_id' => 'speaker_1'],
                ],
            ]),
        ]);

        $service = new ElevenLabsTranscriptionService;
        $result = $this->transcribeChunk($service, 'test-elevenlabs-key');

        $this->assertStringContainsString('[Ejen]: Salam tuan.', $result);
        $this->assertStringContainsString('[Klien]: Ya saya nak tanya pasal pelan takaful.', $result);
    }

    public function test_transcribe_chunk_logs_audio_duration_to_llm_usage_logs(): void
    {
        $organization = Organization::factory()->create();

        Http::fake([
            'api.elevenlabs.io/v1/speech-to-text' => Http::response([
                'text' => 'Test audio',
                'audio_duration_secs' => 125.7,
                'words' => [],
            ]),
        ]);

        $service = new ElevenLabsTranscriptionService;
        $this->transcribeChunk($service, 'test-elevenlabs-key', $organization);

        $this->assertDatabaseHas('llm_usage_logs', [
            'organization_id' => $organization->id,
            'provider' => 'elevenlabs',
            'model' => 'scribe_v2',
            'purpose' => 'transcription_long',
            'audio_seconds' => 126,
        ]);
    }
}
