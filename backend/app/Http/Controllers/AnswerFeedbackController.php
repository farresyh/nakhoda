<?php

namespace App\Http\Controllers;

use App\Models\AnswerFeedback;
use App\Services\AuditLogService;
use Illuminate\Http\Request;

/**
 * Phase 7 (docs/prd.md DASH-5/CONV-6, docs/adr.md ADR-028 #4..9). An
 * `incorrect` answer_feedback row IS the review item (ADR-023 #9) — this
 * controller only ever operates on feedback_type='incorrect' rows, never
 * helpful/not_helpful (those are ratings, not review items, even though
 * review_status defaults 'pending' at the DB level for every type).
 *
 * show() is the one genuinely new leader capability this phase adds: reading
 * another agent's conversation thread. Scope is deliberately narrow (ADR-028
 * #5) — reachable only through an existing, valid answer_feedback row, never
 * a general "read any conversation" endpoint.
 */
class AnswerFeedbackController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLog) {}

    public function index(Request $request)
    {
        $base = AnswerFeedback::query()->where('feedback_type', 'incorrect');

        $query = (clone $base)->with(['agent', 'message', 'reviewedBy']);

        if ($status = $request->query('status')) {
            $query->where('review_status', $status);
        }

        return response()->json([
            'answer_feedback' => $query->orderByDesc('created_at')->paginate(20),
            'counts' => [
                'total' => (clone $base)->count(),
                'pending' => (clone $base)->where('review_status', 'pending')->count(),
                'reviewed' => (clone $base)->where('review_status', 'reviewed')->count(),
            ],
        ]);
    }

    /**
     * ADR-028 #5/#6 — the report itself, its message, the FULL conversation
     * thread that message belongs to, and (#6) the knowledge item/version
     * cited for that specific answer, if any.
     */
    public function show(AnswerFeedback $answerFeedback)
    {
        abort_unless($answerFeedback->feedback_type === 'incorrect', 404);

        $answerFeedback->load([
            'agent',
            'reviewedBy',
            'message.conversation.messages' => fn ($q) => $q->orderBy('created_at'),
            'message.sources.knowledgeVersion.knowledgeItem:id,title,status',
        ]);

        return response()->json(['answer_feedback' => $answerFeedback]);
    }

    /**
     * ADR-028 #7 — acknowledgment only, no resolution workflow. A leader who
     * spots a knowledge gap fixes it separately in the Knowledge Library.
     * internal_note is optional (ADR-028 #7's decision text, closed as a
     * schema gap this session — see the migration docblock).
     */
    public function markReviewed(Request $request, AnswerFeedback $answerFeedback)
    {
        abort_unless($answerFeedback->feedback_type === 'incorrect', 404);

        $data = $request->validate(['internal_note' => ['nullable', 'string', 'max:2000']]);

        $answerFeedback->update([
            'review_status' => 'reviewed',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'internal_note' => $data['internal_note'] ?? null,
        ]);

        $this->auditLog->record('reviewed', $answerFeedback);

        return response()->json(['answer_feedback' => $answerFeedback->fresh(['agent', 'reviewedBy'])]);
    }
}
