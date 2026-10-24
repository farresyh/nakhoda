<?php

namespace Tests\Feature;

use App\Http\Controllers\RecordingAnalysisController;
use App\Jobs\TranscribeRecordingAnalysis;
use App\Models\Organization;
use App\Models\RecordingAnalysis;
use App\Models\User;
use App\Services\ElevenLabsTranscriptionService;
use App\Services\RecordingAnalysisLifecycle;
use App\Support\RecordingProcessingPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RecordingReliabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('r2');
        Queue::fake();
    }

    private function agent(): User
    {
        return User::factory()->create([
            'organization_id' => Organization::factory()->create(['monthly_roleplay_quota' => 1])->id,
            'role' => 'agent', 'status' => 'active',
        ]);
    }

    public function test_unsafe_shared_queue_override_fails_closed_before_work_is_dispatched(): void
    {
        config(['queue.recording_connection' => 'redis', 'queue.connections.redis.retry_after' => 90]);
        $recording = RecordingAnalysis::factory()->make(['processing_token' => (string) Str::uuid()]);
        $this->expectException(\LogicException::class);
        new TranscribeRecordingAnalysis($recording);
    }

    public function test_long_recording_reservation_is_isolated_from_the_short_job_queue(): void
    {
        $this->assertSame('redis', config('queue.connections.recordings.driver'));
        $this->assertSame('recordings', config('queue.connections.recordings.queue'));
        $this->assertGreaterThan(RecordingProcessingPolicy::LEASE_SECONDS, config('queue.connections.recordings.retry_after'));
        $this->assertGreaterThan(RecordingProcessingPolicy::JOB_SECONDS, RecordingProcessingPolicy::LEASE_SECONDS);
        $this->assertSame(90, config('queue.connections.redis.retry_after'));
    }

    public function test_reconciliation_recovers_expired_owned_attempts_but_never_replays_or_changes_legacy_work(): void
    {
        $this->assertArrayHasKey('recordings:reconcile', Artisan::all());
        $agent = $this->agent();
        $identity = ['organization_id' => $agent->organization_id, 'agent_id' => $agent->id];
        $expiredAnalysis = RecordingAnalysis::factory()->create([...$identity, 'status' => 'analyzing',
            'processing_token' => (string) Str::uuid(), 'analysis_version' => 1,
            'processing_expires_at' => now()->subSecond(), 'object_key' => null]);
        $expiredTranscription = RecordingAnalysis::factory()->create([...$identity, 'status' => 'transcribing',
            'processing_token' => (string) Str::uuid(), 'processing_expires_at' => now()->subSecond(), 'object_key' => null]);
        $legacy = RecordingAnalysis::factory()->create([...$identity, 'status' => 'analyzing', 'object_key' => null]);
        $active = RecordingAnalysis::factory()->create([...$identity, 'status' => 'analyzing',
            'processing_token' => (string) Str::uuid(), 'processing_expires_at' => now()->addMinute(), 'object_key' => null]);
        $this->artisan('recordings:reconcile')->assertSuccessful();
        $this->assertSame('ready_for_review', $expiredAnalysis->fresh()->status);
        $this->assertStringContainsString('uncertain', $expiredAnalysis->fresh()->error_message);
        $this->assertSame('failed', $expiredTranscription->fresh()->status);
        $this->assertSame('analyzing', $legacy->fresh()->status);
        $this->assertSame('analyzing', $active->fresh()->status);
        $this->artisan('recordings:reconcile')->assertSuccessful();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_active_recording_cannot_be_deleted_and_lose_its_audio(): void
    {
        $agent = $this->agent();
        $key = "recording-analyses/{$agent->organization_id}/{$agent->id}/synthetic.mp3";
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $agent->organization_id, 'agent_id' => $agent->id,
            'status' => 'transcribing', 'object_key' => $key,
        ]);
        Storage::disk('r2')->put($key, 'Synthetic bytes');
        $this->actingAs($agent)->deleteJson("/api/recording-analyses/{$recording->id}")->assertStatus(409);
        $this->assertModelExists($recording);
        Storage::disk('r2')->assertExists($key);
    }

    public function test_stale_ready_snapshot_cannot_edit_transcript_after_analysis_claim(): void
    {
        $agent = $this->agent();
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $agent->organization_id, 'agent_id' => $agent->id,
            'status' => 'ready_for_review', 'transcript' => 'Original transcript',
        ]);
        $stale = $recording->fresh();
        app(RecordingAnalysisLifecycle::class)->startAnalysis($recording, (string) Str::uuid(), 0);
        $request = Request::create('/audit', 'PUT', ['transcript' => 'Stale edit']);
        $request->setUserResolver(fn () => $agent);
        try {
            app()->call([new RecordingAnalysisController, 'update'], ['request' => $request, 'recordingAnalysis' => $stale]);
            $this->fail('A stale editor must not overwrite a claimed transcript.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame('Original transcript', $recording->fresh()->transcript);
    }

    public function test_same_completed_save_can_be_replayed_without_regeneration_or_compensating_failure(): void
    {
        $agent = $this->agent();
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $agent->organization_id, 'agent_id' => $agent->id,
            'status' => 'ready_for_review', 'transcript' => 'Synthetic transcript',
        ]);
        $token = (string) Str::uuid();
        $this->actingAs($agent)->postJson("/api/recording-analyses/{$recording->id}/start-analysis", [
            'attempt_token' => $token, 'expected_version' => 0,
        ])->assertOk();
        $payload = ['attempt_token' => $token, 'analysis_version' => 1, 'analysis_summary' => 'Winning report',
            'analysis_moments' => [['quote' => 'Quote', 'issue' => 'Issue', 'score' => 50, 'suggestion' => 'Suggestion',
                'better_response_example' => 'Example', 'why' => 'Reason']]];
        $this->putJson("/api/recording-analyses/{$recording->id}/analysis", $payload)->assertOk();
        $this->putJson("/api/recording-analyses/{$recording->id}/analysis", $payload)->assertOk();
        $this->putJson("/api/recording-analyses/{$recording->id}/analysis", [
            'attempt_token' => $token, 'analysis_version' => 1, 'analysis_error' => 'Save response was lost',
        ])->assertOk()->assertJsonPath('recording_analysis.status', 'completed');
        $this->assertSame('Winning report', $recording->fresh()->analysis_summary);
    }

    public function test_stale_analysis_completion_cannot_overwrite_the_current_owner(): void
    {
        $agent = $this->agent();
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $agent->organization_id, 'agent_id' => $agent->id,
            'status' => 'ready_for_review', 'transcript' => 'Synthetic transcript',
        ]);
        $token = (string) Str::uuid();
        $this->actingAs($agent)->postJson("/api/recording-analyses/{$recording->id}/start-analysis", [
            'attempt_token' => $token, 'expected_version' => 0,
        ])->assertOk();
        $this->putJson("/api/recording-analyses/{$recording->id}/analysis", [
            'attempt_token' => (string) Str::uuid(), 'analysis_version' => 1,
            'analysis_summary' => 'Stale output', 'analysis_moments' => [[
                'quote' => 'Synthetic quote', 'issue' => 'Synthetic issue', 'score' => 50,
                'suggestion' => 'Synthetic suggestion', 'better_response_example' => 'Synthetic example', 'why' => 'Synthetic reason',
            ]],
        ])->assertStatus(409);
        $this->assertSame('analyzing', $recording->fresh()->status);
        $this->assertNull($recording->fresh()->analysis_summary);
    }

    public function test_two_preloaded_ready_models_cannot_both_claim_analysis(): void
    {
        $agent = $this->agent();
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $agent->organization_id, 'agent_id' => $agent->id,
            'status' => 'ready_for_review', 'transcript' => 'Synthetic transcript',
        ]);
        $first = $recording->fresh();
        $second = $recording->fresh();
        $request = Request::create('/audit', 'POST', [
            'attempt_token' => (string) Str::uuid(), 'expected_version' => 0,
        ]);
        $request->setUserResolver(fn () => $agent);
        $controller = new RecordingAnalysisController;
        $response = app()->call([$controller, 'startAnalysis'], ['request' => $request, 'recordingAnalysis' => $first]);
        $this->assertSame(200, $response->getStatusCode());
        try {
            app()->call([$controller, 'startAnalysis'], ['request' => $request, 'recordingAnalysis' => $second]);
            $this->fail('A stale ready snapshot must not acquire another generation.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame(1, $recording->fresh()->analysis_version);
        $this->assertSame($request->input('attempt_token'), $response->getData(true)['attempt_token']);
    }

    public function test_failed_duplicate_delivery_cannot_fail_or_delete_an_active_owner(): void
    {
        $agent = $this->agent();
        $key = "recording-analyses/{$agent->organization_id}/{$agent->id}/synthetic.mp3";
        Storage::disk('r2')->put($key, 'synthetic bytes');
        $id = $this->actingAs($agent)->postJson('/api/recording-analyses', ['object_key' => $key])->json('recording_analysis.id');
        $recording = RecordingAnalysis::findOrFail($id);
        $owner = app(RecordingAnalysisLifecycle::class)->claimTranscription($recording, $recording->processing_token);
        $this->assertNotNull($owner);
        (new TranscribeRecordingAnalysis($recording))->failed(new \RuntimeException('synthetic failed delivery'));
        $this->assertSame('transcribing', $recording->fresh()->status);
        Storage::disk('r2')->assertExists($key);
    }

    public function test_overlapping_transcription_delivery_does_not_enter_provider_twice(): void
    {
        $agent = $this->agent();
        $key = "recording-analyses/{$agent->organization_id}/{$agent->id}/synthetic.mp3";
        Storage::disk('r2')->put($key, 'synthetic bytes');
        $id = $this->actingAs($agent)->postJson('/api/recording-analyses', ['object_key' => $key])
            ->assertCreated()->json('recording_analysis.id');
        $recording = RecordingAnalysis::findOrFail($id);
        $calls = 0;
        $service = \Mockery::mock(ElevenLabsTranscriptionService::class);
        $service->shouldReceive('transcribeLongRecording')->andReturnUsing(function () use (&$calls, $recording, &$service) {
            $calls++;
            if ($calls === 1) {
                app()->call([new TranscribeRecordingAnalysis($recording->fresh()), 'handle'], ['transcription' => $service]);
            }

            return 'Synthetic transcript';
        });
        app()->call([new TranscribeRecordingAnalysis($recording), 'handle'], ['transcription' => $service]);
        $this->assertSame(1, $calls);
        $this->assertSame('ready_for_review', $recording->fresh()->status);
        $this->assertNull($recording->fresh()->object_key);
        Http::assertNothingSent();
    }

    public function test_replayed_confirmation_returns_original_record_before_exhausted_quota_without_another_job(): void
    {
        $agent = $this->agent();
        $payload = ['object_key' => "recording-analyses/{$agent->organization_id}/{$agent->id}/synthetic.mp3", 'label' => 'Original'];
        $first = $this->actingAs($agent)->postJson('/api/recording-analyses', $payload)->assertCreated();
        $first->assertJsonPath('recording_analysis.analysis_version', 0);
        $second = $this->postJson('/api/recording-analyses', [...$payload, 'label' => 'Must not replace'])->assertOk();
        $this->assertSame($first->json('recording_analysis.id'), $second->json('recording_analysis.id'));
        $this->assertSame('Original', $second->json('recording_analysis.label'));
        $this->assertSame(1, RecordingAnalysis::count());
        Queue::assertPushed(TranscribeRecordingAnalysis::class, 1);
    }
}
