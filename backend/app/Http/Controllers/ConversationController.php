<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use Illuminate\Http\Request;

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
        $conversation = Conversation::create(['agent_id' => $request->user()->id]);

        return response()->json(['conversation' => $conversation], 201);
    }

    public function index(Request $request)
    {
        $query = Conversation::query()
            ->where('agent_id', $request->user()->id)
            ->withCount('messages')
            ->with(['messages.feedback']);

        if ($search = $request->query('search')) {
            $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('title', $operator, "%{$search}%");
        }

        $conversations = $query->orderByDesc('updated_at')->paginate(20);
        $conversations->getCollection()->transform(fn (Conversation $conversation) => $this->withReviewState($conversation));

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
}
