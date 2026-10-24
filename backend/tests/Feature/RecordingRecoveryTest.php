<?php

namespace Tests\Feature;

use App\Jobs\TranscribeRecordingAnalysis;
use App\Models\Organization;
use App\Models\RecordingAnalysis;
use App\Models\User;
use App\Services\RecordingAnalysisLifecycle;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecordingRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        Storage::fake('r2');
    }

    private function agent(): User
    {
        return User::factory()->create(['organization_id' => Organization::factory()->create()->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_repeated_cleanup_failures_do_not_starve_newer_pending_audio(): void
    {
        $agent = $this->agent();
        $rows = [];
        for ($i = 1; $i <= 105; $i++) {
            $rows[] = RecordingAnalysis::factory()->create([
                'organization_id' => $agent->organization_id, 'agent_id' => $agent->id,
                'object_key' => "synthetic/{$i}.mp3", 'status' => 'failed', 'processing_token' => (string) Str::uuid(),
            ]);
        }
        $disk = \Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('delete')->andReturnUsing(fn ($key) => (int) basename($key, '.mp3') > 100);
        Storage::set('r2', $disk);
        $this->artisan('recordings:reconcile')->assertSuccessful();
        $this->artisan('recordings:reconcile')->assertSuccessful();
        $this->assertNull($rows[104]->fresh()->object_key, 'Persistent oldest failures must not exclude newer cleanup forever.');
        $this->assertNotNull($rows[0]->fresh()->object_key);
        Queue::assertNothingPushed();
    }

    public function test_migration_roundtrip_preserves_legacy_duplicates_and_backfills_one_canonical_identity(): void
    {
        $migration = require database_path('migrations/2026_10_23_000001_add_recording_processing_ownership.php');
        $migration->down();
        $agent = $this->agent();
        $key = "recording-analyses/{$agent->organization_id}/{$agent->id}/synthetic.mp3";
        $data = ['organization_id' => $agent->organization_id, 'agent_id' => $agent->id, 'object_key' => $key, 'status' => 'failed'];
        $first = RecordingAnalysis::factory()->create($data);
        $second = RecordingAnalysis::factory()->create($data);
        $migration->up();
        $this->assertSame(hash('sha256', $key), $first->fresh()->upload_key_hash);
        $this->assertNull($second->fresh()->upload_key_hash);
        $this->assertSame('failed', $first->fresh()->status);
        $this->assertSame(2, DB::table('recording_analyses')->count());
        $this->assertNull($first->fresh()->processing_token);
        $this->assertNull($first->fresh()->processing_expires_at);
        $migration->down();
        $this->assertSame(2, DB::table('recording_analyses')->count());
        $migration->up();
    }

    public function test_identity_survives_successful_audio_cleanup_and_hidden_fields_are_not_serialized(): void
    {
        $agent = $this->agent();
        $key = "recording-analyses/{$agent->organization_id}/{$agent->id}/synthetic.mp3";
        $first = $this->actingAs($agent)->postJson('/api/recording-analyses', ['object_key' => $key])->assertCreated();
        $recording = RecordingAnalysis::findOrFail($first->json('recording_analysis.id'));
        $recording->update(['status' => 'ready_for_review', 'object_key' => null, 'processing_expires_at' => null]);
        $replay = $this->postJson('/api/recording-analyses', ['object_key' => $key])->assertOk();
        $this->assertSame($recording->id, $replay->json('recording_analysis.id'));
        foreach (['upload_key_hash', 'processing_token', 'processing_expires_at', 'audio_cleanup_after'] as $field) {
            $this->assertArrayNotHasKey($field, $replay->json('recording_analysis'));
        }
        Queue::assertPushed(TranscribeRecordingAnalysis::class, 1);
    }

    public function test_failed_cleanup_keeps_reference_and_reconciliation_retries_cleanup_not_generation(): void
    {
        $agent = $this->agent();
        $key = "recording-analyses/{$agent->organization_id}/{$agent->id}/synthetic.mp3";
        $recording = RecordingAnalysis::factory()->create(['organization_id' => $agent->organization_id, 'agent_id' => $agent->id,
            'object_key' => $key, 'status' => 'ready_for_review', 'processing_token' => (string) Str::uuid()]);
        $disk = \Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('delete')->with($key)->once()->andReturnFalse();
        $disk->shouldReceive('delete')->with($key)->once()->andReturnTrue();
        Storage::set('r2', $disk);
        $this->assertFalse(app(RecordingAnalysisLifecycle::class)->cleanupAudio($recording));
        $this->assertSame($key, $recording->fresh()->object_key);
        $this->artisan('recordings:reconcile')->assertSuccessful();
        $this->assertSame($key, $recording->fresh()->object_key, 'A deferred cleanup must not be retried every minute.');
        $this->travel(301)->seconds();
        $this->artisan('recordings:reconcile')->assertSuccessful();
        $this->assertNull($recording->fresh()->object_key);
        $this->assertSame('ready_for_review', $recording->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_expired_or_previous_version_callback_cannot_complete_a_new_attempt(): void
    {
        $agent = $this->agent();
        $recording = RecordingAnalysis::factory()->create(['organization_id' => $agent->organization_id, 'agent_id' => $agent->id,
            'object_key' => null, 'status' => 'ready_for_review']);
        $token = (string) Str::uuid();
        $this->actingAs($agent)->postJson("/api/recording-analyses/{$recording->id}/start-analysis", ['attempt_token' => $token, 'expected_version' => 0])->assertOk();
        $recording->refresh()->update(['processing_expires_at' => now()->subSecond()]);
        $this->artisan('recordings:reconcile')->assertSuccessful();
        $this->postJson("/api/recording-analyses/{$recording->id}/start-analysis", ['attempt_token' => $token, 'expected_version' => 0])->assertStatus(409);
        $newToken = (string) Str::uuid();
        $this->postJson("/api/recording-analyses/{$recording->id}/start-analysis", ['attempt_token' => $newToken, 'expected_version' => 1])->assertOk();
        $this->putJson("/api/recording-analyses/{$recording->id}/analysis", ['attempt_token' => $token, 'analysis_version' => 1, 'analysis_error' => 'Stale failure'])->assertStatus(409);
        $this->assertSame('analyzing', $recording->fresh()->status);
        $this->assertSame(2, $recording->fresh()->analysis_version);
    }

    public function test_legacy_tokenless_analysis_start_is_rejected_without_mutating_state(): void
    {
        $agent = $this->agent();
        $recording = RecordingAnalysis::factory()->create(['organization_id' => $agent->organization_id, 'agent_id' => $agent->id,
            'object_key' => null, 'status' => 'ready_for_review']);
        $this->actingAs($agent)->postJson("/api/recording-analyses/{$recording->id}/start-analysis")->assertStatus(422);
        $this->assertSame('ready_for_review', $recording->fresh()->status);
        $this->assertSame(0, $recording->fresh()->analysis_version);
    }
}
