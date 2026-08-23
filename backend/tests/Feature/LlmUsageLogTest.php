<?php

namespace Tests\Feature;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-069 #4 — POST /api/llm-usage-logs, called from Next.js's
 * after() fire-and-forget spot in completion.ts/roleplay/completion.ts/
 * roleplay/coaching.ts/transcription.ts.
 */
class LlmUsageLogTest extends TestCase
{
    use RefreshDatabase;

    private function agent(): User
    {
        return User::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    public function test_agent_can_record_a_token_based_usage_log(): void
    {
        $agent = $this->agent();

        $response = $this->actingAs($agent)->postJson('/api/llm-usage-logs', [
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'purpose' => 'chat',
            'prompt_tokens' => 120,
            'cached_tokens' => 40,
            'completion_tokens' => 80,
        ])->assertCreated();

        $log = LlmUsageLog::first();
        $this->assertSame($agent->organization_id, $log->organization_id);
        $this->assertSame($agent->id, $log->agent_id);
        $this->assertSame('chat', $log->purpose);
        $this->assertSame(120, $log->prompt_tokens);
        $this->assertSame(40, $log->cached_tokens);
        $this->assertSame(80, $log->completion_tokens);
        $this->assertNull($log->audio_seconds);
        $response->assertJsonPath('llm_usage_log.id', $log->id);
    }

    public function test_agent_can_record_a_knowledge_builder_usage_log(): void
    {
        $agent = $this->agent();

        $this->actingAs($agent)->postJson('/api/llm-usage-logs', [
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'purpose' => 'knowledge_builder',
            'prompt_tokens' => 200,
            'cached_tokens' => 0,
            'completion_tokens' => 300,
        ])->assertCreated();

        $log = LlmUsageLog::first();
        $this->assertSame('knowledge_builder', $log->purpose);
        $this->assertSame(200, $log->prompt_tokens);
        $this->assertSame(300, $log->completion_tokens);
    }

    public function test_agent_can_record_a_duration_based_transcription_log(): void
    {
        $agent = $this->agent();

        $this->actingAs($agent)->postJson('/api/llm-usage-logs', [
            'provider' => 'deepinfra',
            'model' => 'whisper-large-v3-turbo',
            'purpose' => 'transcription_short',
            'audio_seconds' => 45,
        ])->assertCreated();

        $log = LlmUsageLog::first();
        $this->assertSame(45, $log->audio_seconds);
        $this->assertNull($log->prompt_tokens);
    }

    public function test_agent_id_is_always_the_authenticated_user_never_a_payload_field(): void
    {
        $agent = $this->agent();
        $otherAgent = User::factory()->create(['organization_id' => $agent->organization_id, 'role' => 'agent']);

        $this->actingAs($agent)->postJson('/api/llm-usage-logs', [
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'purpose' => 'chat',
            'prompt_tokens' => 10,
            'completion_tokens' => 5,
            'agent_id' => $otherAgent->id,
        ])->assertCreated();

        $this->assertSame($agent->id, LlmUsageLog::first()->agent_id);
    }

    public function test_organization_id_is_always_the_authenticated_users_own_org(): void
    {
        $agent = $this->agent();

        $this->actingAs($agent)->postJson('/api/llm-usage-logs', [
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'purpose' => 'chat',
            'prompt_tokens' => 10,
            'completion_tokens' => 5,
            'organization_id' => Organization::factory()->create()->id,
        ])->assertCreated();

        $this->assertSame($agent->organization_id, LlmUsageLog::first()->organization_id);
    }

    public function test_rejects_an_invalid_purpose(): void
    {
        $agent = $this->agent();

        $this->actingAs($agent)->postJson('/api/llm-usage-logs', [
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'purpose' => 'embedding',
            'prompt_tokens' => 10,
        ])->assertStatus(422);
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/llm-usage-logs', [
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'purpose' => 'chat',
        ])->assertStatus(401);
    }
}
