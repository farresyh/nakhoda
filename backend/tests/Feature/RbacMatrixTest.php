<?php

namespace Tests\Feature;

use App\Models\AnswerFeedback;
use App\Models\Conversation;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Product;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\RoleplayTrainingType;
use App\Models\SourceDocument;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 9 Slice 2 (docs/adr.md ADR-037) — RBAC matrix: every route in
 * routes/api.php tested against both leader and agent roles. Leader-only
 * routes must return 403 for agents; shared routes must be reachable by
 * both roles when accessing resources they own (ownership enforcement is
 * a separate concern from middleware-based RBAC).
 */
class RbacMatrixTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $leader;
    private User $agent;
    private User $otherAgent;

    // Agent-owned fixtures for shared routes with ownership checks
    private Conversation $agentConversation;
    private Message $agentMessage;
    private UnansweredQuestion $agentOwnedQuestion;
    private RoleplaySession $agentSession;
    private Notification $agentNotification;

    // Leader-owned fixtures for the same
    private Conversation $leaderConversation;
    private Message $leaderMessage;
    private UnansweredQuestion $leaderOwnedQuestion;
    private RoleplaySession $leaderSession;
    private Notification $leaderNotification;

    // Org-scoped (no ownership beyond org) — shared by both roles
    private Product $product;
    private KnowledgeCategory $knowledgeCategory;
    private KnowledgeItem $knowledgeItem;
    private KnowledgeItem $targetKnowledgeItem;
    private SourceDocument $sourceDocument;
    private RoleplayTrainingType $roleplayTrainingType;
    private RoleplayScenario $roleplayScenario;
    private RoleplayScenario $agentScenario;
    private UnansweredQuestion $targetUnansweredQuestion;
    private AnswerFeedback $answerFeedback;
    private UnansweredQuestion $unansweredQuestion;

    protected function setUp(): void
    {
        parent::setUp();

        // Security Slice 6 MEDIUM fix — GET /api/llm-credentials now also
        // requires the 'internal' middleware's shared secret (see
        // LlmCredentialsTest for the dedicated test proving a request
        // without it is rejected). This matrix's callAs() simulates the
        // real caller (Next.js's backendFetch()), which always sends it.
        config(['internal.api_secret' => 'test-internal-secret']);

        $this->org = Organization::factory()->create();
        $this->leader = User::factory()->create([
            'organization_id' => $this->org->id, 'role' => 'leader', 'status' => 'active',
        ]);
        $this->agent = User::factory()->create([
            'organization_id' => $this->org->id, 'role' => 'agent', 'status' => 'active',
        ]);
        $this->otherAgent = User::factory()->create([
            'organization_id' => $this->org->id, 'role' => 'agent', 'status' => 'active',
        ]);

        // ── Agent-owned resources ──
        $this->agentConversation = Conversation::factory()->create([
            'organization_id' => $this->org->id, 'agent_id' => $this->agent->id, 'mode' => 'knowledge_assistant',
        ]);
        $this->agentMessage = Message::factory()->create([
            'organization_id' => $this->org->id, 'conversation_id' => $this->agentConversation->id,
            'role' => 'assistant', 'response_status' => 'answered',
        ]);
        $this->agentOwnedQuestion = UnansweredQuestion::factory()->create([
            'organization_id' => $this->org->id, 'agent_id' => $this->agent->id,
            'conversation_id' => $this->agentConversation->id, 'message_id' => $this->agentMessage->id,
            'status' => 'pending_review',
        ]);
        $this->agentSession = RoleplaySession::factory()->create([
            'organization_id' => $this->org->id, 'agent_id' => $this->agent->id,
            'roleplay_scenario_id' => null, 'status' => 'active',
        ]);
        $this->agentNotification = Notification::factory()->create([
            'organization_id' => $this->org->id, 'user_id' => $this->agent->id,
            'type' => 'test', 'title' => 'test',
        ]);

        // ── Leader-owned resources ──
        $this->leaderConversation = Conversation::factory()->create([
            'organization_id' => $this->org->id, 'agent_id' => $this->leader->id, 'mode' => 'knowledge_assistant',
        ]);
        $this->leaderMessage = Message::factory()->create([
            'organization_id' => $this->org->id, 'conversation_id' => $this->leaderConversation->id,
            'role' => 'assistant', 'response_status' => 'answered',
        ]);
        $this->leaderOwnedQuestion = UnansweredQuestion::factory()->create([
            'organization_id' => $this->org->id, 'agent_id' => $this->leader->id, 'status' => 'pending_review',
        ]);
        $this->leaderSession = RoleplaySession::factory()->create([
            'organization_id' => $this->org->id, 'agent_id' => $this->leader->id,
            'roleplay_scenario_id' => null, 'status' => 'active',
        ]);
        $this->leaderNotification = Notification::factory()->create([
            'organization_id' => $this->org->id, 'user_id' => $this->leader->id,
            'type' => 'test', 'title' => 'test',
        ]);

        // ── Org-scoped (no per-user ownership) ──
        $this->product = Product::factory()->create([
            'organization_id' => $this->org->id, 'status' => 'active',
        ]);
        $this->knowledgeCategory = KnowledgeCategory::factory()->create([
            'organization_id' => $this->org->id, 'status' => 'active',
        ]);
        $this->knowledgeItem = KnowledgeItem::factory()->create([
            'organization_id' => $this->org->id, 'status' => 'draft',
        ]);
        KnowledgeVersion::factory()->create([
            'knowledge_item_id' => $this->knowledgeItem->id, 'organization_id' => $this->org->id,
            'version_number' => 1, 'language' => 'ms',
        ]);
        $this->targetKnowledgeItem = KnowledgeItem::factory()->create([
            'organization_id' => $this->org->id, 'status' => 'draft',
        ]);
        KnowledgeVersion::factory()->create([
            'knowledge_item_id' => $this->targetKnowledgeItem->id, 'organization_id' => $this->org->id,
            'version_number' => 1, 'language' => 'ms',
        ]);
        $this->sourceDocument = SourceDocument::factory()->create([
            'organization_id' => $this->org->id, 'status' => 'extracted',
        ]);
        $this->roleplayTrainingType = RoleplayTrainingType::factory()->create([
            'organization_id' => $this->org->id, 'status' => 'active',
        ]);
        $this->roleplayScenario = RoleplayScenario::factory()->create([
            'organization_id' => $this->org->id, 'created_by' => null,
            'training_type_id' => $this->roleplayTrainingType->id, 'status' => 'active',
        ]);
        $this->agentScenario = RoleplayScenario::factory()->create([
            'organization_id' => $this->org->id, 'created_by' => $this->agent->id,
            'training_type_id' => $this->roleplayTrainingType->id, 'status' => 'active',
        ]);
        $this->unansweredQuestion = UnansweredQuestion::factory()->create([
            'organization_id' => $this->org->id, 'agent_id' => $this->agent->id, 'status' => 'pending_review',
        ]);
        $this->targetUnansweredQuestion = UnansweredQuestion::factory()->create([
            'organization_id' => $this->org->id, 'agent_id' => $this->agent->id, 'status' => 'pending_review',
        ]);
        $this->answerFeedback = AnswerFeedback::factory()->create([
            'organization_id' => $this->org->id, 'message_id' => $this->agentMessage->id,
            'review_status' => 'pending', 'feedback_type' => 'incorrect',
        ]);
    }

    // ── ID resolvers ─────────────────────────────────────────────────

    private function idsFor(User $user): array
    {
        $base = [
            '{a}'    => (string) $this->otherAgent->id,
            '{p}'    => (string) $this->product->id,
            '{tt}'   => (string) $this->roleplayTrainingType->id,
            '{kc}'   => (string) $this->knowledgeCategory->id,
            '{ki}'   => (string) $this->knowledgeItem->id,
            '{tki}'  => (string) $this->targetKnowledgeItem->id,
            '{sd}'   => (string) $this->sourceDocument->id,
            '{uq}'   => (string) $this->unansweredQuestion->id,
            '{tuq}'  => (string) $this->targetUnansweredQuestion->id,
            '{af}'   => (string) $this->answerFeedback->id,
        ];

        if ($user->id === $this->agent->id) {
            return $base + [
                '{c}'    => (string) $this->agentConversation->id,
                '{m}'    => (string) $this->agentMessage->id,
                '{rs}'   => (string) $this->agentScenario->id,
                '{rsess}'=> (string) $this->agentSession->id,
                '{n}'    => (string) $this->agentNotification->id,
                '{uq_own}' => (string) $this->agentOwnedQuestion->id,
            ];
        }

        return $base + [
            '{c}'    => (string) $this->leaderConversation->id,
            '{m}'    => (string) $this->leaderMessage->id,
            '{rs}'   => (string) $this->roleplayScenario->id,
            '{rsess}'=> (string) $this->leaderSession->id,
            '{n}'    => (string) $this->leaderNotification->id,
            '{uq_own}' => (string) $this->leaderOwnedQuestion->id,
        ];
    }

    private function resolve(string $url, User $user): string
    {
        $ids = $this->idsFor($user);
        return str_replace(array_keys($ids), array_values($ids), $url);
    }

    private function callAs(User $user, string $method, string $url): \Illuminate\Testing\TestResponse
    {
        $headers = ['X-Internal-Api-Secret' => 'test-internal-secret'];
        $resolved = $this->resolve($url, $user);
        $actor = $this->actingAs($user);

        // getJson's signature is (uri, headers) — the others are
        // (uri, data, headers). Same shared secret either way (see setUp()).
        return $method === 'getJson'
            ? $actor->getJson($resolved, $headers)
            : $actor->{$method}($resolved, [], $headers);
    }

    // ── Leader-only routes ───────────────────────────────────────────

    public static function leaderOnlyRoutes(): array
    {
        return [
            ['getJson', '/api/leader/dashboard'],
            ['getJson', '/api/leader/usage'],
            ['getJson', '/api/leader/settings'],
            ['putJson', '/api/leader/settings'],
            ['getJson', '/api/leader/agents'],
            ['getJson', '/api/leader/leaders'],
            ['postJson', '/api/leader/agents'],
            ['putJson', '/api/leader/agents/{a}'],
            ['postJson', '/api/leader/agents/{a}/deactivate'],
            ['postJson', '/api/leader/agents/{a}/reactivate'],
            ['getJson', '/api/leader/products'],
            ['postJson', '/api/leader/products'],
            ['putJson', '/api/leader/products/{p}'],
            ['postJson', '/api/leader/products/{p}/activate'],
            ['postJson', '/api/leader/products/{p}/deactivate'],
            ['postJson', '/api/leader/roleplay-training-types'],
            ['putJson', '/api/leader/roleplay-training-types/{tt}'],
            ['postJson', '/api/leader/roleplay-training-types/{tt}/activate'],
            ['postJson', '/api/leader/roleplay-training-types/{tt}/deactivate'],
            ['getJson', '/api/leader/knowledge-categories'],
            ['postJson', '/api/leader/knowledge-categories'],
            ['putJson', '/api/leader/knowledge-categories/{kc}'],
            ['postJson', '/api/leader/knowledge-categories/reorder'],
            ['postJson', '/api/leader/knowledge-categories/{kc}/activate'],
            ['postJson', '/api/leader/knowledge-categories/{kc}/deactivate'],
            ['getJson', '/api/leader/knowledge-items'],
            ['postJson', '/api/leader/knowledge-items'],
            ['getJson', '/api/leader/knowledge-items/{ki}'],
            ['getJson', '/api/leader/knowledge-items/{ki}/versions'],
            ['putJson', '/api/leader/knowledge-items/{ki}'],
            ['deleteJson', '/api/leader/knowledge-items/{ki}'],
            ['postJson', '/api/leader/knowledge-items/{ki}/publish'],
            ['postJson', '/api/leader/knowledge-items/{ki}/unpublish'],
            ['postJson', '/api/leader/knowledge-items/{ki}/archive'],
            ['postJson', '/api/leader/knowledge-items/{ki}/restore'],
            ['deleteJson', '/api/leader/knowledge-items/{ki}/pending-version'],
            ['getJson', '/api/leader/knowledge-items/{ki}/similar'],
            ['postJson', '/api/leader/knowledge-items/{ki}/merge-into/{tki}'],
            ['getJson', '/api/leader/source-documents'],
            ['getJson', '/api/leader/source-documents/{sd}'],
            ['postJson', '/api/leader/source-documents/upload'],
            ['postJson', '/api/leader/source-documents/paste'],
            ['postJson', '/api/leader/source-documents/{sd}/retry'],
            ['getJson', '/api/leader/unanswered-questions'],
            ['getJson', '/api/leader/unanswered-questions/{uq}'],
            ['putJson', '/api/leader/unanswered-questions/{uq}/assign'],
            ['postJson', '/api/leader/unanswered-questions/{uq}/merge-into/{tuq}'],
            ['postJson', '/api/leader/unanswered-questions/{uq}/reject'],
            ['postJson', '/api/leader/unanswered-questions/{uq}/resolve'],
            ['getJson', '/api/leader/answer-feedback'],
            ['getJson', '/api/leader/answer-feedback/{af}'],
            ['putJson', '/api/leader/answer-feedback/{af}'],
            ['getJson', '/api/leader/audit-log'],
        ];
    }

    #[DataProvider('leaderOnlyRoutes')]
    public function test_agent_is_forbidden_from_leader_only_route(string $method, string $url): void
    {
        $response = $this->callAs($this->agent, $method, $url);
        $this->assertEquals(403, $response->status(),
            "Expected 403 on {$method} {$url}, got {$response->status()}: {$response->getContent()}"
        );
    }

    #[DataProvider('leaderOnlyRoutes')]
    public function test_leader_is_not_blocked_from_leader_only_route(string $method, string $url): void
    {
        $response = $this->callAs($this->leader, $method, $url);
        $this->assertNotEquals(403, $response->status(),
            "Leader got 403 on {$method} {$url}: {$response->getContent()}"
        );
        $this->assertNotEquals(401, $response->status(),
            "Leader got 401 on {$method} {$url}"
        );
    }

    // ── Shared (agent+leader) routes ──────────────────────────────────

    /**
     * Shared routes where the acting user owns the parameterised resources
     * — both roles are tested with their own data.
     */
    public static function sharedRoutes(): array
    {
        return [
            ['getJson', '/api/me'],
            ['postJson', '/api/logout'],
            ['getJson', '/api/dashboard'],
            ['postJson', '/api/retrieve'],
            ['getJson', '/api/system-settings'],
            ['getJson', '/api/llm-credentials'],
            ['getJson', '/api/usage/check'],
            ['getJson', '/api/conversations'],
            ['postJson', '/api/conversations'],
            ['getJson', '/api/conversations/{c}'],
            ['putJson', '/api/conversations/{c}'],
            ['deleteJson', '/api/conversations/{c}'],
            ['postJson', '/api/conversations/{c}/messages'],
            ['putJson', '/api/messages/{m}'],
            ['postJson', '/api/messages/{m}/sources'],
            ['postJson', '/api/messages/{m}/feedback'],
            ['postJson', '/api/unanswered-questions'],
            ['getJson', '/api/unanswered-questions/{uq_own}'],
            ['getJson', '/api/products'],
            ['getJson', '/api/roleplay-training-types'],
            ['getJson', '/api/roleplay-scenarios'],
            ['postJson', '/api/roleplay-scenarios'],
            ['putJson', '/api/roleplay-scenarios/{rs}'],
            ['postJson', '/api/roleplay-scenarios/{rs}/activate'],
            ['postJson', '/api/roleplay-scenarios/{rs}/deactivate'],
            ['getJson', '/api/roleplay-sessions'],
            ['postJson', '/api/roleplay-sessions'],
            ['getJson', '/api/roleplay-sessions/{rsess}'],
            ['postJson', '/api/roleplay-sessions/{rsess}/messages'],
            ['postJson', '/api/roleplay-sessions/{rsess}/end'],
            ['putJson', '/api/roleplay-sessions/{rsess}/coaching-report'],
            ['postJson', '/api/roleplay-sessions/{rsess}/restart'],
            ['getJson', '/api/notifications'],
            ['putJson', '/api/notifications/{n}/read'],
            ['putJson', '/api/notifications/read-all'],
        ];
    }

    #[DataProvider('sharedRoutes')]
    public function test_agent_is_not_blocked_from_shared_route(string $method, string $url): void
    {
        $response = $this->callAs($this->agent, $method, $url);
        $this->assertNotEquals(403, $response->status(),
            "Agent got 403 on shared {$method} {$url}: {$response->getContent()}"
        );
        $this->assertNotEquals(401, $response->status(),
            "Agent got 401 on shared {$method} {$url}"
        );
    }

    #[DataProvider('sharedRoutes')]
    public function test_leader_is_not_blocked_from_shared_route(string $method, string $url): void
    {
        $response = $this->callAs($this->leader, $method, $url);
        $this->assertNotEquals(403, $response->status(),
            "Leader got 403 on shared {$method} {$url}: {$response->getContent()}"
        );
        $this->assertNotEquals(401, $response->status(),
            "Leader got 401 on shared {$method} {$url}"
        );
    }
}
