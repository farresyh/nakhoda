<?php

use App\Http\Controllers\AgentController;
use App\Http\Controllers\AnswerFeedbackController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\ClientRecordController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FaraidController;
use App\Http\Controllers\FaraidSettlementController;
use App\Http\Controllers\KnowledgeCategoryController;
use App\Http\Controllers\KnowledgeChunkController;
use App\Http\Controllers\KnowledgeDeadlineController;
use App\Http\Controllers\KnowledgeDraftPreviewController;
use App\Http\Controllers\KnowledgeItemController;
use App\Http\Controllers\LlmCredentialsController;
use App\Http\Controllers\LlmUsageLogController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PlatformLeaderAcpController;
use App\Http\Controllers\PlatformLlmBalanceController;
use App\Http\Controllers\PlatformOrganizationController;
use App\Http\Controllers\PlatformSharingGroupController;
use App\Http\Controllers\PlatformSubscriptionExpiryPreviewController;
use App\Http\Controllers\PlatformSupportTicketController;
use App\Http\Controllers\PlatformUsageAnalyticsController;
use App\Http\Controllers\PlatformUserController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RecordingAnalysisController;
use App\Http\Controllers\ReRankerLogController;
use App\Http\Controllers\RetrievalController;
use App\Http\Controllers\RoleplayScenarioController;
use App\Http\Controllers\RoleplaySessionController;
use App\Http\Controllers\RoleplayTrainingTypeController;
use App\Http\Controllers\RoleplayTurnController;
use App\Http\Controllers\SchedulerHealthController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SourceDocumentController;
use App\Http\Controllers\SubscriptionPaymentController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\SystemSettingController;
use App\Http\Controllers\UnansweredQuestionController;
use App\Http\Controllers\UsageController;
use Illuminate\Support\Facades\Route;

// An independent observer pulls this token-gated, non-cacheable probe. No session required.
Route::get('/ops/scheduler-health', SchedulerHealthController::class);

// Public — frontend calls GET /sanctum/csrf-cookie before this (ADR-003).
// throttle:6,1 (docs/adr.md ADR-072 follow-up) — mirrors forgot-password's
// existing limit below; this endpoint had none at all before, and the
// backend is directly reachable (api.appnakhoda.com), not only through the
// frontend proxy, so this is real brute-force exposure, not theoretical.
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

// Deliberately public and CSRF-protected (ADR-043/114). A user can explicitly
// sign out even if their session has just expired. Clearing the routing hint
// belongs to the stateful response middleware, not to the UI's profile probe.
Route::post('/logout', [AuthController::class, 'logout']);

// docs/adr.md ADR-068 — self-service forgot-password. Public, no auth
// (a logged-out user by definition can't be authenticated to request one).
// Both setup/recovery steps are rate limited. The broker independently
// throttles issuance for a given address; redemption requires a valid link.
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:6,1');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1');

Route::middleware(['auth:sanctum', 'account.active', 'credentials.session', 'credentials.ready'])->group(function () {
    // ADR-111: the only protected-route exceptions for pending password
    // change. Public recovery and session cleanup remain available above.
    Route::get('/me', [AuthController::class, 'me'])->withoutMiddleware('credentials.ready');
    Route::post('/change-password', [AuthController::class, 'changePassword'])
        ->withoutMiddleware('credentials.ready')
        ->middleware('throttle:6,1');
    Route::put('/me', [AuthController::class, 'update']);

    // Notification infra minimum (docs/adr.md ADR-016, ADR-024 #7/#9, ADR-070) —
    // any authenticated role (platform_admin also receives support ticket notifications);
    // NotificationController scopes strictly by user_id = auth()->id().
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::put('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::put('/notifications/read-all', [NotificationController::class, 'markAllRead']);

    // Organization-scoped user endpoints — platform_admin has organization_id=null
    // (OrganizationScope no-ops for null), so this middleware refuses platform_admin
    // with 403 rather than leaking cross-tenant rows or crashing on null organization.
    Route::middleware('organization')->group(function () {
        // Phase 7 (docs/prd.md HOME-3..6, docs/adr.md ADR-028 #3) — Agent Home
        // Dashboard. Bare path, not /agent/* — no such prefix exists anywhere
        // else in this file, every agent-facing/shared route stays bare
        // (ADR-028 #3's explicit symmetry check).
        Route::get('/dashboard', [DashboardController::class, 'agentIndex']);

        // Phase 4 (docs/prd.md §10) — agent + leader accessible, not
        // leader-only, unlike everything else in this file so far.
        Route::post('/retrieve', [RetrievalController::class, 'retrieve']);
        // docs/adr.md ADR-080 #3 — re-fetch a specific chunk by id when the
        // agent picks a disambiguation option; completion.ts never trusts
        // client-echoed chunk content.
        Route::get('/knowledge-chunks/{id}', [KnowledgeChunkController::class, 'show']);
        Route::get('/knowledge-deadlines', [KnowledgeDeadlineController::class, 'index']);
        Route::post('/knowledge-deadlines/{item}/check', [KnowledgeDeadlineController::class, 'check'])->whereNumber('item');
        Route::get('/system-settings', [SystemSettingController::class, 'show']);

        // docs/adr.md ADR-035 #1/#2 — server-to-server only, called from
        // Next.js's backendFetch(), never the browser directly. Security Slice 6
        // MEDIUM fix: auth:sanctum alone can't tell a Next.js-relayed request
        // apart from the same authenticated user's own browser hitting this path
        // directly (same session cookie either way) — 'internal' requires the
        // INTERNAL_API_SECRET header a browser never has.
        Route::middleware('internal')->controller(LlmCredentialsController::class)->group(function () {
            Route::get('/llm-credentials', 'show');
            // Same decision, with the existing role policy for leader tools.
            Route::get('/leader/llm-credentials', 'show')->middleware('leader');
        });

        // docs/adr.md ADR-029/ADR-032 — completion.ts calls this before the
        // gatekeeper runs (chat pool); RoleplaySessionController checks
        // UsageService directly in-process for the roleplay pool, no HTTP
        // round-trip needed there.
        Route::get('/usage/check', [UsageController::class, 'check']);

        // docs/adr.md ADR-069 #4 — token/duration usage log for cost tracking,
        // called from Next.js's after() fire-and-forget spot, same pattern as
        // /api/messages/{message} — no `internal` middleware, see the
        // controller's own docblock for why.
        Route::post('/llm-usage-logs', [LlmUsageLogController::class, 'store']);
        Route::get('/conversations', [ConversationController::class, 'index']);
        Route::post('/conversations', [ConversationController::class, 'store']);
        Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
        Route::put('/conversations/{conversation}', [ConversationController::class, 'update']);
        Route::delete('/conversations/{conversation}', [ConversationController::class, 'destroy']);
        Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store']);
        // docs/adr.md ADR-082 #1/#3 — completion.ts's per-turn history-fetch for
        // conversation memory: last `limit` answered (question, answer) pairs
        // only, oldest-first, never unbounded (unlike GET /conversations/{id}
        // which the AI Knowledge Builder uses, ADR-035 #4 — deliberately
        // different class of risk, see ADR-082 #9).
        Route::get('/conversations/{conversation}/messages/history', [MessageController::class, 'history']);
        Route::put('/messages/{message}', [MessageController::class, 'update']);
        Route::post('/messages/{message}/sources', [MessageController::class, 'storeSources']);
        Route::post('/messages/{message}/feedback', [MessageController::class, 'storeFeedback']);
        // docs/adr.md ADR-038 follow-up #52 — one row per reRankChunks() call,
        // sufficient or insufficient, called from completion.ts's after().
        Route::post('/messages/{message}/re-ranker-log', [ReRankerLogController::class, 'store']);
        // docs/adr.md ADR-080 #4 — patches the unanswered_questions row created
        // for $message (the original disambiguation message) once the agent's
        // pick has produced an answer. Informational only, doesn't touch status.
        Route::post('/messages/{message}/agent-selected-chunk', [MessageController::class, 'storeAgentSelection']);
        // docs/adr.md ADR-087 #4 — patches the unanswered_questions row with
        // OpenAI web search draft answer, query, and sources for leader review.
        Route::post('/messages/{message}/web-draft', [MessageController::class, 'storeWebDraft']);

        // Phase 5 (docs/prd.md §8.10 UQ-1, docs/adr.md ADR-024 #2) — called from
        // completion.ts after /api/retrieve returns sufficient=false. Leader-
        // facing review/resolve endpoints are added under /leader below in a
        // later slice.
        Route::post('/unanswered-questions', [UnansweredQuestionController::class, 'store']);
        // UQ-12 — agent-facing, strict per-agent ownership (not leader's
        // org-wide /leader/unanswered-questions/{id}).
        Route::get('/unanswered-questions/{unansweredQuestion}', [UnansweredQuestionController::class, 'showOwn']);

        // Read-only, agent+leader accessible — CHAT-4's knowledge-scope selector
        // and Phase 6's scenario form both need the product list, and neither is
        // a leader-only screen. Bug found while building Phase 6 (docs/adr.md
        // ADR-026): the frontend's listProducts() had been calling
        // /api/leader/products all along, which 403s for an agent — the chat
        // scope selector was silently degrading to an empty product list for
        // every agent since Phase 4. This route + the frontend fix in the same
        // commit resolve both call sites at once.
        Route::get('/products', [ProductController::class, 'index']);

        // Phase 6 (docs/prd.md §8.5 ROLE-2/4/12, docs/adr.md ADR-017, ADR-026)
        // — agent+leader accessible, ownership (created_by) scopes behavior
        // inside the controller, not the route (ADR-026 #7). Leader-only
        // training-type management is under /leader below.
        Route::get('/roleplay-training-types', [RoleplayTrainingTypeController::class, 'index']);
        Route::get('/roleplay-scenarios', [RoleplayScenarioController::class, 'index']);
        Route::post('/roleplay-scenarios', [RoleplayScenarioController::class, 'store']);
        Route::put('/roleplay-scenarios/{roleplayScenario}', [RoleplayScenarioController::class, 'update']);
        Route::post('/roleplay-scenarios/{roleplayScenario}/activate', [RoleplayScenarioController::class, 'activate']);
        Route::post('/roleplay-scenarios/{roleplayScenario}/deactivate', [RoleplayScenarioController::class, 'deactivate']);

        // ROLE-1..7 (docs/adr.md ADR-026) — a session belongs to exactly the
        // agent who started it (same ownership bar as /api/conversations).
        // Turn completion itself is a Next.js concern (/llm/roleplay-turn).
        Route::get('/roleplay-practice-presets', [RoleplaySessionController::class, 'practicePresets']);
        Route::post('/roleplay-sessions/practice', [RoleplaySessionController::class, 'startPractice']);
        Route::get('/roleplay-sessions', [RoleplaySessionController::class, 'index']);
        Route::post('/roleplay-sessions', [RoleplaySessionController::class, 'store']);
        Route::get('/roleplay-sessions/{roleplaySession}', [RoleplaySessionController::class, 'show']);
        Route::post('/roleplay-sessions/{roleplaySession}/messages', [RoleplaySessionController::class, 'storeMessage']);
        Route::post('/roleplay-sessions/{roleplaySession}/end', [RoleplaySessionController::class, 'end']);
        Route::put('/roleplay-sessions/{roleplaySession}/coaching-report', [RoleplaySessionController::class, 'storeCoachingReport']);
        Route::post('/roleplay-sessions/{roleplaySession}/restart', [RoleplaySessionController::class, 'restart']);

        // ADR-106: only the authenticated Next handler may reserve or publish a generated turn.
        Route::prefix('/roleplay-sessions/{roleplaySession}/turns/{turnId}')->middleware('internal')->group(function () {
            Route::post('/claim', [RoleplayTurnController::class, 'claim'])->whereUuid('turnId');
            Route::put('/', [RoleplayTurnController::class, 'complete'])->whereUuid('turnId');
            Route::post('/release', [RoleplayTurnController::class, 'release'])->whereUuid('turnId');
        });

        // docs/adr.md ADR-040 #10/#17 — "Analyze a Recording" (On-the-Spot Coach
        // only). Fully agent-scoped, no leader route anywhere for this table —
        // ownership checked inside the controller (same bar as
        // /api/conversations), not via middleware.
        Route::get('/recording-analyses', [RecordingAnalysisController::class, 'index']);
        Route::post('/recording-analyses/presign-upload', [RecordingAnalysisController::class, 'presignUpload']);
        Route::post('/recording-analyses', [RecordingAnalysisController::class, 'store']);
        Route::get('/recording-analyses/{recordingAnalysis}', [RecordingAnalysisController::class, 'show']);
        Route::put('/recording-analyses/{recordingAnalysis}', [RecordingAnalysisController::class, 'update']);
        Route::post('/recording-analyses/{recordingAnalysis}/start-analysis', [RecordingAnalysisController::class, 'startAnalysis']);
        Route::put('/recording-analyses/{recordingAnalysis}/analysis', [RecordingAnalysisController::class, 'storeAnalysis']);
        Route::delete('/recording-analyses/{recordingAnalysis}', [RecordingAnalysisController::class, 'destroy']);

        // docs/adr.md ADR-077 — Client Tracker, generic for every org (not
        // module-gated, unlike Calculators). Agent+leader accessible; #2's
        // visibility split (agent=own, leader=org-wide view-only on agent rows)
        // is enforced inside the controller, same bar as recording-analyses.
        Route::get('/client-records', [ClientRecordController::class, 'index']);
        Route::post('/client-records', [ClientRecordController::class, 'store']);
        // docs/adr.md ADR-083 — bulk import. POST to /client-records/import
        // (declared before the {clientRecord} PUT/DELETE for route clarity;
        // POST never collides with the PUT/DELETE resource binding anyway).
        Route::post('/client-records/import/preview', [ClientRecordController::class, 'previewImport']);
        Route::post('/client-records/import', [ClientRecordController::class, 'import']);
        Route::put('/client-records/{clientRecord}', [ClientRecordController::class, 'update']);
        Route::delete('/client-records/{clientRecord}', [ClientRecordController::class, 'destroy']);

        // docs/adr.md ADR-057 #3 — rule explanation register. Platform-level,
        // deliberately OUTSIDE the module:faraid_calculator gate (an org without
        // the module still needs to explain rules it sees in old results/
        // snapshots) — same reasoning as faraid_rule_sources (ADR-054 #5).
        Route::get('/faraid/rules', [FaraidController::class, 'rules']);

        // docs/adr.md ADR-049 — Faraid Calculator, Release 1A. Gated by
        // enabled_modules (opt-in per org, ADR-049 #1) AND owner-scoped inside
        // the controller (same bar as recording-analyses above) — the module
        // gate alone would still let one org member see another's case.
        Route::middleware('module:faraid_calculator')->group(function () {
            Route::post('/faraid/calculate', [FaraidController::class, 'calculate']);
            Route::post('/faraid/validate', [FaraidController::class, 'validateCalculation']);
            // docs/adr.md ADR-054 #4, PRD-faraid.md §31.3 — "frontend must not
            // hard-code active rule version".
            Route::get('/faraid/profiles', [FaraidController::class, 'profiles']);
            Route::get('/faraid/profiles/{key}', [FaraidController::class, 'showProfile']);
            Route::get('/faraid/cases', [FaraidController::class, 'index']);
            Route::get('/faraid/cases/{faraidCase}', [FaraidController::class, 'show']);
            Route::delete('/faraid/cases/{faraidCase}', [FaraidController::class, 'destroy']);

            // docs/adr.md ADR-058 — VERIFIED_INTERNAL reviewer workflow.
            // Leader-only (route group) + org-scoped (global scope); the review
            // queue deliberately breaks the owner privacy bar (a leader reviews
            // another member's case) while tenant isolation stays intact.
            Route::middleware('leader')->group(function () {
                Route::get('/faraid/review-queue', [FaraidController::class, 'reviewQueue']);
                Route::post('/faraid/cases/{faraidCase}/verify', [FaraidController::class, 'verify']);
            });

            // docs/adr.md ADR-050 #10 — estate workflow (Release 1B), org needs
            // BOTH faraid_calculator (outer group) AND faraid_estate.
            Route::middleware('module:faraid_estate')->group(function () {
                Route::post('/faraid/cases', [FaraidController::class, 'store']);
                Route::put('/faraid/cases/{faraidCase}', [FaraidController::class, 'update']);
                Route::post('/faraid/cases/{faraidCase}/lock', [FaraidController::class, 'lock']);

                // docs/adr.md ADR-061 #4 — Release 2 (Munasakhat + Takharuj),
                // org needs ALL THREE: faraid_calculator (outer) + faraid_estate
                // (this group) + faraid_settlement (this nested group).
                Route::middleware('module:faraid_settlement')->group(function () {
                    Route::post('/faraid/cases/{faraidCase}/munasakhat', [FaraidController::class, 'munasakhat']);

                    // docs/adr.md ADR-061 — Takharuj settlement CRUD + transitions.
                    Route::get('/faraid/cases/{faraidCase}/settlements', [FaraidSettlementController::class, 'index']);
                    Route::post('/faraid/cases/{faraidCase}/settlements', [FaraidSettlementController::class, 'store']);
                    Route::get('/faraid/settlements/{settlement}', [FaraidSettlementController::class, 'show']);
                    Route::put('/faraid/settlements/{settlement}', [FaraidSettlementController::class, 'update']);
                    Route::patch('/faraid/settlements/{settlement}/status', [FaraidSettlementController::class, 'transition']);
                    Route::delete('/faraid/settlements/{settlement}', [FaraidSettlementController::class, 'destroy']);
                });
            });
        });

        // docs/adr.md ADR-070 — Support Ticket, agent+leader accessible (not
        // /leader/*): #1's visibility split (agent=own only, leader=org-wide)
        // is enforced inside the controller, same bar as recording-analyses.
        Route::get('/support-tickets', [SupportTicketController::class, 'index']);
        Route::post('/support-tickets', [SupportTicketController::class, 'store']);
        Route::get('/support-tickets/{supportTicket}', [SupportTicketController::class, 'show']);
        Route::put('/support-tickets/{supportTicket}', [SupportTicketController::class, 'update']);
        Route::delete('/support-tickets/{supportTicket}', [SupportTicketController::class, 'destroy']);
        Route::post('/support-tickets/{supportTicket}/messages', [SupportTicketController::class, 'storeMessage']);
        Route::post('/support-tickets/attachments/presign', [SupportTicketController::class, 'presignAttachment']);
        Route::get('/support-tickets/{supportTicket}/attachments/{attachment}/download', [SupportTicketController::class, 'downloadAttachment']);
    });

    // Leader/Admin Portal (AUTH-2) — USER-1..USER-5.
    Route::middleware('leader')->prefix('leader')->group(function () {
        // Phase 7 (docs/prd.md DASH-1..4, docs/adr.md ADR-028 #14..16).
        Route::get('/dashboard', [DashboardController::class, 'leaderIndex']);

        // docs/adr.md ADR-032 #2 — the leader Usage page.
        Route::get('/usage', [UsageController::class, 'leaderIndex']);

        // AUDIT-4 (docs/prd.md §8.14, docs/adr.md ADR-035 #1/#3).
        Route::get('/settings', [SettingsController::class, 'show']);
        Route::put('/settings', [SettingsController::class, 'update']);

        Route::get('/agents', [AgentController::class, 'index']);
        Route::get('/leaders', [AgentController::class, 'leaders']);
        Route::post('/agents', [AgentController::class, 'store']);
        Route::put('/agents/{agent}', [AgentController::class, 'update']);
        Route::post('/agents/{agent}/deactivate', [AgentController::class, 'deactivate']);
        Route::post('/agents/{agent}/reactivate', [AgentController::class, 'reactivate']);
        // docs/adr.md ADR-065 #5 — own-org agent only.
        Route::post('/agents/{agent}/reset-password', [AgentController::class, 'resetPassword']);

        // PROD-1, PROD-2.
        Route::get('/products', [ProductController::class, 'index']);
        Route::post('/products', [ProductController::class, 'store']);
        Route::put('/products/{product}', [ProductController::class, 'update']);
        Route::post('/products/{product}/activate', [ProductController::class, 'activate']);
        Route::post('/products/{product}/deactivate', [ProductController::class, 'deactivate']);

        // ROLE-2 admin (docs/adr.md ADR-026 #6) — leader-only management;
        // read access for the scenario-create dropdown is the top-level
        // GET /roleplay-training-types above.
        Route::post('/roleplay-training-types', [RoleplayTrainingTypeController::class, 'store']);
        Route::put('/roleplay-training-types/{roleplayTrainingType}', [RoleplayTrainingTypeController::class, 'update']);
        Route::post('/roleplay-training-types/{roleplayTrainingType}/activate', [RoleplayTrainingTypeController::class, 'activate']);
        Route::post('/roleplay-training-types/{roleplayTrainingType}/deactivate', [RoleplayTrainingTypeController::class, 'deactivate']);

        // PROD-3.
        Route::get('/knowledge-categories', [KnowledgeCategoryController::class, 'index']);
        Route::post('/knowledge-categories', [KnowledgeCategoryController::class, 'store']);
        Route::put('/knowledge-categories/{knowledgeCategory}', [KnowledgeCategoryController::class, 'update']);
        Route::post('/knowledge-categories/reorder', [KnowledgeCategoryController::class, 'reorder']);
        Route::post('/knowledge-categories/{knowledgeCategory}/activate', [KnowledgeCategoryController::class, 'activate']);
        Route::post('/knowledge-categories/{knowledgeCategory}/deactivate', [KnowledgeCategoryController::class, 'deactivate']);

        // KNOW-1, KNOW-2, KNOW-7. Lifecycle transitions (publish/unpublish/archive/restore) are a separate controller.
        Route::get('/knowledge-items', [KnowledgeItemController::class, 'index']);
        Route::post('/knowledge-items', [KnowledgeItemController::class, 'store']);
        Route::get('/knowledge-items/{knowledgeItem}', [KnowledgeItemController::class, 'show']);
        Route::post('/knowledge-items/{knowledgeItem}/draft-preview', KnowledgeDraftPreviewController::class)
            ->middleware('throttle:knowledge-preview');
        Route::get('/knowledge-items/{knowledgeItem}/versions', [KnowledgeItemController::class, 'versions']);
        Route::put('/knowledge-items/{knowledgeItem}', [KnowledgeItemController::class, 'update']);
        Route::delete('/knowledge-items/{knowledgeItem}', [KnowledgeItemController::class, 'destroy']);
        Route::post('/knowledge-items/{knowledgeItem}/publish', [KnowledgeItemController::class, 'publish']);
        Route::post('/knowledge-items/{knowledgeItem}/unpublish', [KnowledgeItemController::class, 'unpublish']);
        Route::post('/knowledge-items/{knowledgeItem}/archive', [KnowledgeItemController::class, 'archive']);
        Route::post('/knowledge-items/{knowledgeItem}/restore', [KnowledgeItemController::class, 'restore']);
        Route::delete('/knowledge-items/{knowledgeItem}/pending-version', [KnowledgeItemController::class, 'discardPendingVersion']);
        // DOC-9 + the one new DOC-5 action (docs/adr.md ADR-022 #4).
        Route::get('/knowledge-items/{knowledgeItem}/similar', [KnowledgeItemController::class, 'similar']);
        Route::post('/knowledge-items/{knowledgeItem}/merge-into/{target}', [KnowledgeItemController::class, 'mergeInto']);

        // DOC-1..DOC-3, DOC-8 (docs/adr.md ADR-022). AI-suggestion (Tier 2) has
        // no route here — it's a Next.js concern per ADR-004/ADR-022 #5.
        Route::get('/source-documents', [SourceDocumentController::class, 'index']);
        Route::get('/source-documents/{sourceDocument}', [SourceDocumentController::class, 'show']);
        Route::post('/source-documents/upload', [SourceDocumentController::class, 'storeUpload']);
        Route::post('/source-documents/paste', [SourceDocumentController::class, 'storePaste']);
        Route::post('/source-documents/{sourceDocument}/retry', [SourceDocumentController::class, 'retry']);

        // UQ-5..10/13 (docs/prd.md §8.10, docs/adr.md ADR-024).
        Route::get('/unanswered-questions', [UnansweredQuestionController::class, 'index']);
        Route::get('/unanswered-questions/{unansweredQuestion}', [UnansweredQuestionController::class, 'show']);
        Route::put('/unanswered-questions/{unansweredQuestion}/assign', [UnansweredQuestionController::class, 'assign']);
        Route::post('/unanswered-questions/{unansweredQuestion}/merge-into/{target}', [UnansweredQuestionController::class, 'mergeInto']);
        Route::post('/unanswered-questions/{unansweredQuestion}/reject', [UnansweredQuestionController::class, 'reject']);
        Route::post('/unanswered-questions/{unansweredQuestion}/resolve', [UnansweredQuestionController::class, 'resolve']);

        // DASH-5/CONV-6 (docs/adr.md ADR-028 #4..9) — "Reported Answers".
        Route::get('/answer-feedback', [AnswerFeedbackController::class, 'index']);
        Route::get('/answer-feedback/{answerFeedback}', [AnswerFeedbackController::class, 'show']);
        Route::put('/answer-feedback/{answerFeedback}', [AnswerFeedbackController::class, 'markReviewed']);

        // AUDIT-8 (docs/prd.md §8.14, docs/adr.md ADR-035 #6).
        Route::get('/audit-log', [AuditLogController::class, 'index']);
    });

    // docs/adr.md ADR-044 #2 — a platform_admin (organization_id=null) is
    // still authenticated via the same auth:sanctum/account.active guard
    // above, but is neither a leader nor an agent of any org, so this group
    // sits beside (not inside) the 'leader' group. Build-order #1: index
    // only, proves the role/middleware wiring — org creation, subscription
    // recording, and suspend land in later slices (ADR-044 Consequence).
    Route::middleware('platform_admin')->prefix('platform')->group(function () {
        Route::get('/organizations', [PlatformOrganizationController::class, 'index']);
        Route::get('/subscription-expiry-preview', PlatformSubscriptionExpiryPreviewController::class);
        Route::post('/organizations', [PlatformOrganizationController::class, 'store']);
        Route::get('/organizations/{organization}', [PlatformOrganizationController::class, 'show']);
        Route::post('/organizations/{organization}/suspend', [PlatformOrganizationController::class, 'suspend']);
        Route::post('/organizations/{organization}/reactivate', [PlatformOrganizationController::class, 'reactivate']);

        // docs/adr.md ADR-065 #5 — platform admin can reset any user
        // (leader/agent, cross-org). The org-scoped roster powers the
        // org-detail page's reset buttons.
        Route::get('/organizations/{organization}/users', [PlatformUserController::class, 'users']);
        Route::put('/organizations/{organization}/users/{userId}/acp-assignment', PlatformLeaderAcpController::class)->whereNumber('userId');
        Route::post('/users/{user}/reset-password', [PlatformUserController::class, 'resetPassword']);

        // docs/adr.md ADR-044 #4/#5/#6.
        Route::get('/organizations/{organization}/subscription-payments', [SubscriptionPaymentController::class, 'index']);
        Route::post('/organizations/{organization}/subscription-payments/presign-receipt', [SubscriptionPaymentController::class, 'presignReceiptUpload']);
        Route::post('/organizations/{organization}/subscription-payments', [SubscriptionPaymentController::class, 'store']);
        Route::patch('/organizations/{organization}/subscription-payments/{subscriptionPayment}', [SubscriptionPaymentController::class, 'correct']);
        Route::post('/organizations/{organization}/subscription-payments/{subscriptionPayment}/void', [SubscriptionPaymentController::class, 'voidPayment']);
        Route::post('/organizations/{organization}/subscription-payments/{subscriptionPayment}/receipt-upload', [SubscriptionPaymentController::class, 'presignMissingReceipt']);
        Route::post('/organizations/{organization}/subscription-payments/{subscriptionPayment}/receipt', [SubscriptionPaymentController::class, 'attachReceipt']);
        Route::get('/organizations/{organization}/subscription-payments/{subscriptionPayment}/download-receipt', [SubscriptionPaymentController::class, 'downloadReceipt']);

        // docs/adr.md ADR-045 — the one actual-assign call site (#1).
        Route::post('/organizations/{organization}/assign-sharing-group', [PlatformOrganizationController::class, 'assignSharingGroup']);

        // docs/adr.md ADR-046 #7 — org-specific custom feature module toggle.
        Route::post('/organizations/{organization}/assign-modules', [PlatformOrganizationController::class, 'assignModules']);

        // docs/adr.md ADR-045 Consequence — group entity CRUD only, never
        // the org-to-group assignment itself (that's the route above).
        Route::get('/sharing-groups', [PlatformSharingGroupController::class, 'index']);
        Route::post('/sharing-groups', [PlatformSharingGroupController::class, 'store']);
        Route::put('/sharing-groups/{sharingGroup}', [PlatformSharingGroupController::class, 'update']);
        Route::delete('/sharing-groups/{sharingGroup}', [PlatformSharingGroupController::class, 'destroy']);

        // docs/adr.md ADR-069 #2 — cross-org usage report, date-range
        // (not calendar-month enforcement). index() = every org's totals,
        // show() = one org's per-agent drill-down, both pools.
        Route::get('/usage-analytics', [PlatformUsageAnalyticsController::class, 'index']);
        Route::get('/usage-analytics/{organization}', [PlatformUsageAnalyticsController::class, 'show']);

        // docs/adr.md ADR-069 #7, ADR-086 — "Balance Provider" page.
        // DeepSeek and ElevenLabs support live balance API refresh.
        Route::get('/llm-provider-balances', [PlatformLlmBalanceController::class, 'index']);
        Route::post('/llm-provider-balances', [PlatformLlmBalanceController::class, 'store']);
        Route::post('/llm-provider-balances/refresh-deepseek', [PlatformLlmBalanceController::class, 'refreshDeepseek']);
        Route::post('/llm-provider-balances/refresh-elevenlabs', [PlatformLlmBalanceController::class, 'refreshElevenlabs']);

        // docs/adr.md ADR-070 — founder-side. Cross-org (OrganizationScope
        // no-ops for a platform_admin, same as usage-analytics above).
        // Status changes (#2) live here only, never on the org-side controller.
        Route::get('/support-tickets', [PlatformSupportTicketController::class, 'index']);
        Route::get('/support-tickets/{supportTicket}', [PlatformSupportTicketController::class, 'show']);
        Route::post('/support-tickets/{supportTicket}/messages', [PlatformSupportTicketController::class, 'storeMessage']);
        Route::put('/support-tickets/{supportTicket}/status', [PlatformSupportTicketController::class, 'updateStatus']);
        Route::put('/support-tickets/{supportTicket}/priority', [PlatformSupportTicketController::class, 'updatePriority']);
        Route::get('/support-tickets/{supportTicket}/attachments/{attachment}/download', [PlatformSupportTicketController::class, 'downloadAttachment']);
    });
});
