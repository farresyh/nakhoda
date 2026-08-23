<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\ReRankerLog;
use Illuminate\Http\Request;

/**
 * docs/adr.md ADR-038 follow-up #52. Called from Next.js's completion.ts,
 * same after() fire-and-forget spot as /messages/{message}/sources — one
 * call per reRankChunks() verdict, sufficient or insufficient. Route-scoped
 * under /messages/{message}, same ownership-check shape as
 * MessageController::storeSources()/storeFeedback(), not a flat
 * /re-ranker-logs endpoint with message_id in the payload.
 */
class ReRankerLogController extends Controller
{
    public function store(Request $request, Message $message)
    {
        abort_if($message->conversation->agent_id !== $request->user()->id, 403, 'Not your conversation.');

        $data = $request->validate([
            'question_text' => ['required', 'string'],
            'model' => ['required', 'string', 'max:100'],
            'sufficient' => ['required', 'boolean'],
            // 'present', not 'required' — both arrays are legitimately empty
            // (insufficient verdict has no relevant chunks; a knowledge base
            // with zero chunks retrieved has neither).
            'relevant_chunk_indices' => ['present', 'array'],
            'relevant_chunk_indices.*' => ['integer', 'min:0'],
            'reasoning' => ['required', 'string'],
            'chunk_similarity_scores' => ['present', 'array'],
            'chunk_similarity_scores.*' => ['numeric', 'between:0,1'],
        ]);

        $log = ReRankerLog::create([
            ...$data,
            'organization_id' => $request->user()->organization_id,
            'message_id' => $message->id,
        ]);

        return response()->json(['re_ranker_log' => $log], 201);
    }
}
