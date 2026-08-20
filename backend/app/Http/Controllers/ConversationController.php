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
            abort(403, 'Only leaders can start a Teach the Assistant conversation.');
        }

        $conversation = Conversation::create([
            'agent_id' => $request->user()->id,
            'mode' => $data['mode'] ?? 'knowledge_assistant',
        ]);

        return response()->json(['conversation' => $conversation], 201);
    }

    public function index(Request $request)
    {
        // This endpoint backs /chat/history (Knowledge Assistant only) —
        // a knowledge_builder-mode conversation is a leader-authoring
        // thread, not a chat-history item, and stays invisible here.
        $query = Conversation::query()
            ->where('agent_id', $request->user()->id)
            ->where('mode', 'knowledge_assistant')
            ->withCount('messages')
            ->with(['messages.feedback'])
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
}
