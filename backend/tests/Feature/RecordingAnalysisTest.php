<?php

namespace Tests\Feature;

use App\Jobs\TranscribeRecordingAnalysis;
use App\Models\Organization;
use App\Models\RecordingAnalysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * docs/adr.md ADR-040 #10/#17 — "Analyze a Recording" backend pipeline.
 * Every route is agent-scoped, strictly — no leader route exists at all for
 * this table, and a leader hitting an agent's own recording route gets the
 * same 403 a different agent would (checked via ownership, not role).
 */
class RecordingAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Presigned-URL generation is pure SigV4 signing, no network call —
        // fake-but-valid-shaped credentials are enough for it to succeed in
        // tests without a real R2 bucket.
        config([
            'filesystems.disks.r2.key' => 'test-access-key',
            'filesystems.disks.r2.secret' => 'test-secret-key',
            'filesystems.disks.r2.bucket' => 'test-bucket',
            'filesystems.disks.r2.endpoint' => 'https://test-account.r2.cloudflarestorage.com',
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

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    private function analysisAttempt(RecordingAnalysis $recording): array
    {
        $token = (string) Str::uuid();
        $recording->update([
            'processing_token' => $token, 'processing_expires_at' => now()->addMinutes(6), 'analysis_version' => 1,
        ]);

        return ['attempt_token' => $token, 'analysis_version' => 1];
    }

    public function test_presign_upload_returns_a_url_and_an_object_key_scoped_to_the_requesting_agent(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $response = $this->actingAs($agent)
            ->postJson('/api/recording-analyses/presign-upload', ['extension' => 'm4a'])
            ->assertOk();

        $objectKey = $response->json('object_key');
        $this->assertStringStartsWith("recording-analyses/{$organization->id}/{$agent->id}/", $objectKey);
        $this->assertStringEndsWith('.m4a', $objectKey);
        $this->assertNotEmpty($response->json('upload_url'));
    }

    public function test_confirming_an_upload_creates_a_row_and_dispatches_transcription(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $objectKey = "recording-analyses/{$organization->id}/{$agent->id}/".fake()->uuid().'.m4a';

        $response = $this->actingAs($agent)
            ->postJson('/api/recording-analyses', [
                'object_key' => $objectKey,
                'label' => 'Lawatan sekolah ABC',
                'duration_seconds' => 3600,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('recording_analyses', [
            'id' => $response->json('recording_analysis.id'),
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'uploaded',
        ]);
        Queue::assertPushed(TranscribeRecordingAnalysis::class);
    }

    public function test_confirming_an_upload_is_blocked_once_the_roleplay_pool_is_exhausted(): void
    {
        // docs/adr.md ADR-040 #12 — same roleplay pool RoleplaySessionController
        // gates, same block behavior (422, no dispatch).
        Queue::fake();
        $organization = Organization::factory()->create(['monthly_roleplay_quota' => 1]);
        $agent = $this->agent($organization);
        RecordingAnalysis::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $objectKey = "recording-analyses/{$organization->id}/{$agent->id}/".fake()->uuid().'.m4a';

        $this->actingAs($agent)
            ->postJson('/api/recording-analyses', ['object_key' => $objectKey])
            ->assertStatus(422);

        Queue::assertNotPushed(TranscribeRecordingAnalysis::class);
    }

    public function test_confirming_an_upload_with_another_agents_object_key_prefix_is_rejected(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $foreignKey = "recording-analyses/{$organization->id}/{$otherAgent->id}/".fake()->uuid().'.m4a';

        $this->actingAs($agent)
            ->postJson('/api/recording-analyses', ['object_key' => $foreignKey])
            ->assertForbidden();
    }

    public function test_an_agent_cannot_view_another_agents_recording_even_in_the_same_organization(): void
    {
        $organization = Organization::factory()->create();
        $owner = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $owner->id,
        ]);

        $this->actingAs($otherAgent)
            ->getJson("/api/recording-analyses/{$recording->id}")
            ->assertForbidden();
    }

    public function test_a_leader_gets_the_same_forbidden_response_as_a_non_owning_agent(): void
    {
        // ADR-040 #17 — no leader route exists for this table; a leader
        // hitting an agent's recording is treated exactly like any other
        // non-owner, via the same ownership check, not a role check.
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $leader = $this->leader($organization);
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
        ]);

        $this->actingAs($leader)
            ->getJson("/api/recording-analyses/{$recording->id}")
            ->assertForbidden();
    }

    public function test_index_only_ever_returns_the_requesting_agents_own_recordings(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        RecordingAnalysis::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        RecordingAnalysis::factory()->create(['organization_id' => $organization->id, 'agent_id' => $otherAgent->id]);

        $response = $this->actingAs($agent)->getJson('/api/recording-analyses')->assertOk();

        $this->assertCount(1, $response->json('recording_analyses.data'));
    }

    public function test_transcript_can_only_be_edited_while_ready_for_review(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'transcribing',
        ]);

        $this->actingAs($agent)
            ->putJson("/api/recording-analyses/{$recording->id}", ['transcript' => 'Edited text'])
            ->assertStatus(422);

        $recording->update(['status' => 'ready_for_review', 'transcript' => 'Original text']);
        $this->actingAs($agent)
            ->putJson("/api/recording-analyses/{$recording->id}", ['transcript' => 'Edited text'])
            ->assertOk()
            ->assertJson(['recording_analysis' => ['transcript' => 'Edited text']]);
    }

    public function test_start_analysis_requires_ready_for_review_and_flips_to_analyzing(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'uploaded',
        ]);

        $this->actingAs($agent)
            ->postJson("/api/recording-analyses/{$recording->id}/start-analysis", [
                'attempt_token' => (string) Str::uuid(), 'expected_version' => 0,
            ])
            ->assertStatus(409);

        $recording->update(['status' => 'ready_for_review', 'transcript' => 'Some transcript']);
        $this->actingAs($agent)
            ->postJson("/api/recording-analyses/{$recording->id}/start-analysis", [
                'attempt_token' => (string) Str::uuid(), 'expected_version' => 0,
            ])
            ->assertOk()
            ->assertJson(['recording_analysis' => ['status' => 'analyzing']]);
    }

    public function test_storing_a_successful_analysis_completes_the_recording(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'analyzing',
        ]);

        $response = $this->actingAs($agent)
            ->putJson("/api/recording-analyses/{$recording->id}/analysis", [
                ...$this->analysisAttempt($recording),
                'analysis_summary' => 'Overall solid, missed one objection.',
                'analysis_moments' => [
                    [
                        'quote' => 'Harga ni mahal la.',
                        'issue' => 'No empathy first',
                        'score' => 55,
                        'suggestion' => 'Acknowledge then reframe value',
                        'better_response_example' => 'Saya faham harga tu penting. Boleh saya tanya apa yang paling cikgu risaukan?',
                        'why' => 'Reduces defensiveness',
                    ],
                ],
            ])
            ->assertOk();

        $this->assertSame('completed', $response->json('recording_analysis.status'));
        $this->assertCount(1, $response->json('recording_analysis.analysis_moments'));
        $this->assertSame(55, $response->json('recording_analysis.analysis_moments.0.score'));
        $this->assertSame(
            'Saya faham harga tu penting. Boleh saya tanya apa yang paling cikgu risaukan?',
            $response->json('recording_analysis.analysis_moments.0.better_response_example')
        );
    }

    public function test_storing_an_analysis_moment_without_a_score_or_example_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'analyzing',
        ]);

        $this->actingAs($agent)
            ->putJson("/api/recording-analyses/{$recording->id}/analysis", [
                ...$this->analysisAttempt($recording),
                'analysis_summary' => 'Summary',
                'analysis_moments' => [
                    ['quote' => 'Harga ni mahal.', 'issue' => 'No empathy', 'suggestion' => 'Acknowledge', 'why' => 'Better'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['analysis_moments.0.score', 'analysis_moments.0.better_response_example']);
    }

    public function test_storing_a_failed_analysis_reverts_to_ready_for_review_instead_of_a_dead_end(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $recording = RecordingAnalysis::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'analyzing',
        ]);

        $response = $this->actingAs($agent)
            ->putJson("/api/recording-analyses/{$recording->id}/analysis", [
                ...$this->analysisAttempt($recording),
                'analysis_error' => 'The model call timed out.',
            ])
            ->assertOk();

        $this->assertSame('ready_for_review', $response->json('recording_analysis.status'));
        $this->assertSame('The model call timed out.', $response->json('recording_analysis.error_message'));
    }
}
