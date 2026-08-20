<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\UnansweredQuestion;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CONV-1/2/3/7 (docs/prd.md §8.4, docs/adr.md ADR-023 #2/#13 slice 5). A
 * conversation is created only when Next.js's /llm/chat route decides one is
 * needed (agent clicked "New Chat", or sent a first message with none
 * active). No auto-timeout, no server-side "close" action — a conversation
 * stays open indefinitely until the agent explicitly starts a new one.
 *
 * Every method here is scoped to "belongs to the requesting agent", a
 * stricter check than plain org-scoping (same pattern as MessageController)
 * — an agent only ever sees/touches their own conversations (CONV-2 "own
 * conversations"), not their org's as a whole.
 */
class ConversationController extends Controller
{
    public function store(Request $request)
    {
        // docs/adr.md ADR-035 #5 — AI Knowledge Builder reuses this same
        // endpoint with mode='knowledge_builder'; default keeps every
        // existing caller (Knowledge Assistant's "New Chat") unaffected.
        // docs/adr.md ADR-071 #1 — Scenario Builder adds a third value,
        // same reuse reasoning.
        $data = $request->validate(['mode' => ['sometimes', Rule::in(['knowledge_assistant', 'knowledge_builder', 'scenario_builder'])]]);

        // Security Slice 6 LOW fix — AI Knowledge Builder is a leader-only
        // feature (ADR-035 #5); this route has no 'leader' middleware
        // (agents legitimately call it for their own Knowledge Assistant
        // chats), so an agent could previously pass mode=knowledge_builder
        // too. Harmless (still their own conversation, still org-scoped),
        // but sloppy gating — reject explicitly instead of relying on the
        // frontend to never send it. Scenario Builder is leader-only too
        // (ADR-071 #7) — same guard, same reasoning.
        if (in_array($data['mode'] ?? null, ['knowledge_builder', 'scenario_builder'], true) && $request->user()->role !== 'leader') {
            abort(403, 'Only leaders can start a Builder conversation.');
        }

        $conversation = Conversation::create([
            'agent_id' => $request->user()->id,
            'mode' => $data['mode'] ?? 'knowledge_assistant',
        ]);

        return response()->json(['conversation' => $conversation], 201);
    }

    public function index(Request $request)
    {
        // ADR-074 #5 — 'mode' is now a multi-value filter, default
        // ['knowledge_assistant'] so /chat/history (which never sends this
        // param) gets byte-identical behaviour to before this change.
        $data = $request->validate([
            'mode' => ['sometimes', 'array'],
            'mode.*' => [Rule::in(['knowledge_assistant', 'knowledge_builder', 'scenario_builder'])],
        ]);
        $modes = $data['mode'] ?? ['knowledge_assistant'];

        // ADR-074 #2 — a knowledge_builder/scenario_builder conversation
        // only belongs in the list while it has no successful draft yet
        // (a draft already has its own home in Knowledge Library /
        // roleplay-scenarios, surfacing it again here is a duplicate path,
        // not new value). knowledge_assistant has no such concept — every
        // row of that mode is always included, same as before.
        $query = Conversation::query()
            ->where('agent_id', $request->user()->id)
            ->where(function ($q) use ($modes) {
                if (in_array('knowledge_builder', $modes, true)) {
                    $q->orWhere(fn ($q2) => $q2->where('mode', 'knowledge_builder')->whereDoesntHave('knowledgeVersions'));
                }
                if (in_array('scenario_builder', $modes, true)) {
                    $q->orWhere(fn ($q2) => $q2->where('mode', 'scenario_builder')->whereDoesntHave('roleplayScenarios'));
                }
                if (in_array('knowledge_assistant', $modes, true)) {
                    $q->orWhere('mode', 'knowledge_assistant');
                }
            })
            ->withCount('messages')
            // ADR-074 #7 — ordered by created_at so the builder-mode label
            // (first agent-role message, computed below) is deterministic;
            // knowledge_assistant's review_state/resolved_question below
            // don't care about message order, so this is safe for both.
            ->with(['messages' => fn ($q) => $q->orderBy('created_at')->with('feedback')])
            // UQ-12 — badge for the agent's history list; only resolved ones
            // are worth surfacing here (a still-pending question has
            // nothing new to show yet).
            ->with(['unansweredQuestions' => fn ($q) => $q->whereIn('status', UnansweredQuestion::RESOLVED_STATUSES)->latest('resolved_at')]);

        if ($search = $request->query('search')) {
            $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('title', $operator, "%{$search}%");
        }

        $conversations = $query->orderByDesc('updated_at')->paginate(20);
        $conversations->getCollection()->transform(function (Conversation $conversation) {
            $this->withReviewState($conversation);
            $this->withResolvedQuestion($conversation);
            $this->withBuilderLabel($conversation);

            return $conversation;
        });

        return response()->json(['conversations' => $conversations]);
    }

    public function show(Request $request, Conversation $conversation)
    {
        abort_if($conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        $conversation->load(['messages' => fn ($q) => $q->orderBy('created_at'), 'messages.feedback']);

        return response()->json(['conversation' => $this->withReviewState($conversation)]);
    }

    public function update(Request $request, Conversation $conversation)
    {
        abort_if($conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);
        $conversation->update($data);

        return response()->json(['conversation' => $conversation->fresh()]);
    }

    public function destroy(Request $request, Conversation $conversation)
    {
        abort_if($conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        $conversation->delete();

        return response()->json(status: 204);
    }

    /**
     * CONV-7 — 'pending'/'reviewed' if any message in this conversation has
     * an `incorrect` report, null otherwise. answer_feedback capture itself
     * (CONV-4/5/6) is slice 6 — this only ever displays what's there, there's
     * no way to actually create one until that slice lands.
     */
    private function withReviewState(Conversation $conversation): Conversation
    {
        $feedbacks = $conversation->messages->pluck('feedback')->filter();
        $conversation->setAttribute(
            'review_state',
            $feedbacks->contains(fn ($f) => $f->review_status === 'pending')
                ? 'pending'
                : ($feedbacks->isNotEmpty() ? 'reviewed' : null)
        );

        return $conversation;
    }

    /**
     * UQ-12 (docs/adr.md ADR-024 #5/#8) — the most recently resolved
     * unanswered question tied to this conversation, if any, so
     * `/chat/history` can show a badge linking to `/chat/questions/{id}`.
     * Most conversations will have at most one; the most recent wins if a
     * long-running thread somehow has several.
     */
    private function withResolvedQuestion(Conversation $conversation): Conversation
    {
        $resolved = $conversation->unansweredQuestions->first();
        $conversation->setAttribute(
            'resolved_question',
            $resolved ? ['id' => $resolved->id, 'status' => $resolved->status] : null
        );

        return $conversation;
    }

    /**
     * ADR-074 #7 — Builder Sessions card label: first ~60 chars of the
     * leader's own first message (role=agent), computed at response time,
     * never stored (no title-gen LLM call for Builder — cosmetic label
     * doesn't justify the cost). null for knowledge_assistant rows, which
     * use the real `title` field instead.
     */
    private function withBuilderLabel(Conversation $conversation): Conversation
    {
        $label = null;

        if (in_array($conversation->mode, ['knowledge_builder', 'scenario_builder'], true)) {
            $firstAgentMessage = $conversation->messages->firstWhere('role', 'agent');
            $label = $firstAgentMessage ? mb_substr($firstAgentMessage->content, 0, 60) : null;
        }

        $conversation->setAttribute('builder_label', $label);

        return $conversation;
    }
}
