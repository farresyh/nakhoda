<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-087 — Web search fallback & self-learning knowledge ingestion.
 */
class WebSearchFallbackTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    public function test_system_settings_exposes_enable_web_search_fallback_default_true(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $response = $this->actingAs($agent)->getJson('/api/system-settings')->assertOk();
        $this->assertTrue($response->json('enable_web_search_fallback'));
    }

    public function test_leader_can_toggle_enable_web_search_fallback(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $response = $this->actingAs($leader)->putJson('/api/leader/settings', [
            'enable_web_search_fallback' => false,
        ])->assertOk();

        $this->assertFalse($response->json('system_settings.enable_web_search_fallback'));

        $setting = SystemSetting::where('organization_id', $organization->id)->first();
        $this->assertFalse($setting->enable_web_search_fallback);
    }

    public function test_message_accepts_web_search_answered_and_sources(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $createRes = $this->actingAs($agent)->postJson("/api/conversations/{$conversation->id}/messages", [
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ])->assertCreated();

        $messageId = $createRes->json('message.id');

        $sources = [
            ['title' => 'LHDN Tax Relief 2026', 'url' => 'https://www.hasil.gov.my/tax-relief'],
        ];

        $updateRes = $this->actingAs($agent)->putJson("/api/messages/{$messageId}", [
            'content' => 'Pelepasan gaya hidup adalah RM2,500.',
            'response_status' => 'web_search_answered',
            'web_search_sources' => $sources,
        ])->assertOk();

        $this->assertSame('web_search_answered', $updateRes->json('message.response_status'));
        $this->assertSame($sources, $updateRes->json('message.web_search_sources'));
    }

    public function test_history_includes_web_search_answered_messages(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'agent',
            'content' => 'Berapa pelepasan gaya hidup?',
        ]);

        Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'Pelepasan gaya hidup sehingga RM2,500.',
            'response_status' => 'web_search_answered',
        ]);

        $response = $this->actingAs($agent)->getJson("/api/conversations/{$conversation->id}/messages/history")->assertOk();
        $pairs = $response->json('pairs');

        $this->assertCount(1, $pairs);
        $this->assertSame('Berapa pelepasan gaya hidup?', $pairs[0]['question']);
        $this->assertSame('Pelepasan gaya hidup sehingga RM2,500.', $pairs[0]['answer']);
    }

    public function test_agent_can_store_web_draft_to_unanswered_questions(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $assistantMessage = Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'response_status' => 'insufficient',
        ]);

        $unansweredQuestion = UnansweredQuestion::create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'message_id' => $assistantMessage->id,
            'agent_id' => $agent->id,
            'question_text' => 'Berapa pelepasan gaya hidup LHDN?',
            'status' => 'pending_review',
        ]);

        $sources = [
            ['title' => 'LHDN Official', 'url' => 'https://hasil.gov.my'],
        ];

        $response = $this->actingAs($agent)->postJson("/api/messages/{$assistantMessage->id}/web-draft", [
            'web_search_query' => 'pelepasan cukai gaya hidup lhdn 2026',
            'web_draft_answer' => 'RM2,500 untuk buku, internet, sukan.',
            'web_search_sources' => $sources,
        ])->assertOk();

        $this->assertTrue($response->json('updated'));

        $unansweredQuestion->refresh();
        $this->assertSame('pelepasan cukai gaya hidup lhdn 2026', $unansweredQuestion->web_search_query);
        $this->assertSame('RM2,500 untuk buku, internet, sukan.', $unansweredQuestion->web_draft_answer);
        $this->assertSame($sources, $unansweredQuestion->web_search_sources);
    }

    public function test_cannot_store_web_draft_on_other_agents_message(): void
    {
        $organization = Organization::factory()->create();
        $owner = $this->agent($organization);
        $other = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $owner->id]);

        $assistantMessage = Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
        ]);

        $this->actingAs($other)->postJson("/api/messages/{$assistantMessage->id}/web-draft", [
            'web_search_query' => 'query',
            'web_draft_answer' => 'answer',
        ])->assertForbidden();
    }
}

