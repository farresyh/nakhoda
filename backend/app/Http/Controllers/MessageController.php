<?php

namespace App\Http\Controllers;

use App\Models\AnswerFeedback;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\UnansweredQuestion;
use App\Services\ChatMessageCompletion;
use App\Services\MessageTransitions;
use App\Services\MessageWriter;
use App\Support\ChatCompletionRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Backs /llm/chat (Next.js) — every message and its sources are persisted
 * here, never in Next.js (docs/adr.md ADR-004). A conversation belongs to
 * exactly the agent who started it (CONV-2 "own conversations") — this is
 * an ownership check, stricter than plain org-scoping, done explicitly per
 * method (no Policy classes in this codebase, same as everywhere else).
 *
 * The role=assistant row backing a streamed answer is write-ahead
 * (docs/adr.md ADR-023 #7) — store() creates it with content=null,
 * response_status='in_progress' BEFORE the LLM call starts; update() fills
 * it in afterward. If that follow-up call never arrives, the row is left
 * stuck at 'in_progress' for the Phase-4-slice-7 sweep job (not built yet)
 * to eventually mark 'sync_failed' — this controller does nothing about
 * that itself.
 */
class MessageController extends Controller
{
    public function store(Request $request, Conversation $conversation)
    {
        abort_if($conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        $data = $request->validate([
            'role' => ['required', Rule::in(['agent', 'assistant'])],
            'content' => ['nullable', 'string'],
            // docs/adr.md ADR-093 decision 3 — the enum is still accepted here so
            // the writer can reject an illegal birth with a validation response
            // rather than silently dropping the field.
            'response_status' => ['nullable', Rule::in(MessageTransitions::ALL_STATUSES)],
        ]);

        $message = app(MessageWriter::class)->create($conversation, $request->user(), $data);

        return response()->json([
            'message' => $message,
            ...($message->role === 'assistant' ? ['chat_completion_version' => 1, 'chat_atomic_faq' => true] : []),
        ], 201);
    }

    /**
     * docs/adr.md ADR-082 #1/#3, ADR-087 — conversation memory for the Knowledge
     * Assistant: the last `limit` (question, answer) pairs whose assistant
     * row is `response_status='answered'` or `web_search_answered`, oldest-first
     * (ready to prepend as-is before the current turn in completion.ts's `messages` array).
     * Every other response_status (canned/blocked/insufficient/
     * disambiguation/etc., ADR-082 #3) is excluded — a zero-cost canned
     * reply isn't a real conversational turn and would mislead the model's
     * tone/context. The question for each answer is simply the nearest
     * preceding role='agent' row (ADR-023 #7's write-ahead pattern always
     * writes agent-then-assistant in strict sequence, never interleaved
     * with another conversation's rows) — no explicit question_message_id
     * link exists or is needed.
     */
    public function history(Request $request, Conversation $conversation)
    {
        abort_if($conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        $data = $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:20']]);
        $limit = $data['limit'] ?? 3;

        $answers = $conversation->messages()
            ->where('role', 'assistant')
            ->whereIn('response_status', ['answered', 'web_search_answered'])
            // ADR-093 decision 7 — an answered row with no content is not an
            // answer, so it must never re-enter conversation memory. The SQL
            // predicate drops null/empty/ASCII-blank rows before the window is
            // applied; the PHP pass below also drops invisible-only content
            // (Str::trim understands the ADR-092 blank boundary).
            ->whereNotNull('content')
            ->whereRaw("TRIM(content) <> ''")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'content'])
            ->reject(fn (Message $answer) => Str::trim((string) $answer->content) === '')
            ->values();

        $pairs = $answers->reverse()->values()->map(function (Message $answer) use ($conversation) {
            $question = $conversation->messages()
                ->where('role', 'agent')
                ->where('id', '<', $answer->id)
                ->orderByDesc('id')
                ->first(['content']);

            return ['question' => $question?->content, 'answer' => $answer->content];
        })->filter(fn (array $pair) => $pair['question'] !== null)->values();

        return response()->json(['pairs' => $pairs]);
    }

    public function update(Request $request, Message $message)
    {
        abort_if($message->conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        if (ChatCompletionRequest::hasVersionedIntent($request)) {
            $status = $request->input('response_status');
            $sourceCount = match ($status) {
                MessageTransitions::ANSWERED => 'min:1',
                MessageTransitions::GATEKEEPER_MATCH => 'size:1',
                default => 'size:0',
            };
            $data = $request->validate([
                'completion_version' => ['required', 'integer:strict', Rule::in([1])],
                'content' => ['present', 'required_if:response_status,answered,gatekeeper_match', 'nullable', 'string', 'prohibited_if:response_status,sync_failed'],
                'response_status' => ['required', Rule::in(MessageTransitions::VERSIONED_STATUSES)],
                // docs/adr.md ADR-093 decision 4 — shape only. Existence and
                // tenancy are answered inside MessageWriter::assertVisibleSources
                // so a foreign id cannot be distinguished from a missing one.
                'sources' => ['present', 'array', $sourceCount, MessageWriter::sourceShapeRule()],
            ]);

            // Validate the old TrimStrings blank boundary without changing the
            // exact answer bytes acknowledged by protocol 1.
            if (MessageTransitions::requiresNonBlankContent($data['response_status']) && Str::trim($data['content']) === '') {
                throw ValidationException::withMessages(['content' => 'The content field must not be blank.']);
            }

            $completed = app(ChatMessageCompletion::class)->complete($message, $request->user(), $data);

            return response()->json(['message' => $completed, 'chat_completion_version' => 1]);
        }

        $data = $request->validate([
            'content' => ['nullable', 'string'],
            'response_status' => ['required', Rule::in(MessageTransitions::ALL_STATUSES)],
            // docs/adr.md ADR-080 #2 — only meaningful when
            // response_status='disambiguation'; array shape enforced by the
            // caller (completion.ts), not re-validated field-by-field here.
            'disambiguation_options' => ['nullable', 'array'],
            // docs/adr.md ADR-087 — only meaningful when
            // response_status='web_search_answered'; citations array {title, url}.
            'web_search_sources' => ['nullable', 'array'],
        ]);

        $message = app(MessageWriter::class)->update($message, $request->user(), $data);

        return response()->json(['message' => $message]);
    }

    public function storeSources(Request $request, Message $message)
    {
        abort_if($message->conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        $data = $request->validate([
            // docs/adr.md ADR-093 decisions 4/5 — shape only, then a
            // replace-set write for non-terminal rows inside the writer.
            'sources' => ['required', 'array', MessageWriter::sourceShapeRule()],
        ]);

        $sources = app(MessageWriter::class)->replaceSources($message, $request->user(), $data['sources']);

        return response()->json(['sources' => $sources], 201);
    }

    /**
     * CONV-4/5/6 (docs/prd.md §8.4, docs/adr.md ADR-023 #9) — one feedback
     * row per message (upsert, migration-enforced unique on message_id):
     * 'helpful'/'not_helpful' is a plain satisfaction signal, 'incorrect' IS
     * the leader review item (review_status starts 'pending' — DASH-5/CONV-7
     * read this row directly, there's no separate table). Only ever
     * meaningful on an assistant message — an agent can't rate their own
     * question.
     */
    public function storeFeedback(Request $request, Message $message)
    {
        abort_if($message->conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');
        abort_if($message->role !== 'assistant', 422, 'Only an assistant message can receive feedback.');

        $data = $request->validate([
            'feedback_type' => ['required', Rule::in(['helpful', 'not_helpful', 'incorrect'])],
            'reason' => ['nullable', 'string'],
        ]);

        $feedback = AnswerFeedback::updateOrCreate(
            ['message_id' => $message->id],
            [
                'organization_id' => $request->user()->organization_id,
                'agent_id' => $request->user()->id,
                'feedback_type' => $data['feedback_type'],
                'reason' => $data['reason'] ?? null,
                'review_status' => 'pending',
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]
        );

        return response()->json(['feedback' => $feedback], 201);
    }

    /**
     * docs/adr.md ADR-080 #4 — called from completion.ts's after() once the
     * agent's disambiguation pick has produced a full answer. `$message` is
     * the ORIGINAL disambiguation message (response_status='disambiguation'),
     * not the new answer message — used to locate the unanswered_questions
     * row created back when insufficient was first detected (ADR-080 #2
     * still creates that row unconditionally, so leader visibility is never
     * lost regardless of what the agent does next). Informational only —
     * does not touch `status`/the leader review workflow. Best-effort: no
     * matching row (e.g. leader already resolved it) is a no-op, not an
     * error, same fail-open spirit as every other after() call site.
     */
    public function storeAgentSelection(Request $request, Message $message)
    {
        abort_if($message->conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        $data = $request->validate([
            'chunk_label' => ['required', 'string'],
        ]);

        $question = UnansweredQuestion::where('message_id', $message->id)->first();
        if (! $question) {
            return response()->json(['updated' => false]);
        }

        $question->update([
            'agent_selected_chunk_label' => $data['chunk_label'],
            'agent_selected_at' => now(),
        ]);

        return response()->json(['updated' => true]);
    }

    /**
     * docs/adr.md ADR-087 #4 — called from completion.ts's after() when an
     * OpenAI web search turn produces an answer for the agent. Updates the
     * matching unanswered_questions row (located via message_id) with the
     * sanitized search query, the draft answer, and the citations/sources.
     */
    public function storeWebDraft(Request $request, Message $message)
    {
        abort_if($message->conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        $data = $request->validate([
            'web_search_query' => ['required', 'string'],
            'web_draft_answer' => ['required', 'string'],
            'web_search_sources' => ['nullable', 'array'],
        ]);

        $question = UnansweredQuestion::where('message_id', $message->id)->first();
        if (! $question) {
            return response()->json(['updated' => false]);
        }

        $question->update([
            'web_search_query' => $data['web_search_query'],
            'web_draft_answer' => $data['web_draft_answer'],
            'web_search_sources' => $data['web_search_sources'] ?? null,
        ]);

        return response()->json(['updated' => true]);
    }
}
