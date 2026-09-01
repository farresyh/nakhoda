<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pgvector\Laravel\Vector;

/**
 * Phase 5 (docs/prd.md §8.10, docs/adr.md ADR-024). Created from Next.js
 * after /api/retrieve returns sufficient=false (ADR-024 #2) — not by
 * RetrievalController itself. question_text/scope/product_id/category_id
 * are a snapshot of the turn, not a live read through message_id.
 */
#[Fillable([
    'organization_id', 'conversation_id', 'message_id', 'agent_id', 'question_text',
    'scope', 'product_id', 'category_id', 'status', 'assigned_to',
    'similar_question_count', 'best_match_id', 'best_match_similarity', 'merged_into_id',
    'knowledge_item_id', 'resolution_answer_text', 'missing_context', 'resolved_by', 'resolved_at', 'embedding',
    'agent_selected_chunk_label', 'agent_selected_at',
    'web_search_query', 'web_draft_answer', 'web_search_sources',
])]
class UnansweredQuestion extends Model
{
    use BelongsToOrganization, HasFactory;

    // Shared with UnansweredQuestionController and ConversationController
    // (the latter needs RESOLVED_STATUSES for UQ-12's /chat/history badge)
    // — one definition of the coarse All/Pending/Resolved grouping.
    public const PENDING_STATUSES = ['pending_review', 'in_review'];

    public const RESOLVED_STATUSES = ['published_as_knowledge', 'resolved_without_knowledge'];

    protected function casts(): array
    {
        return [
            'embedding' => Vector::class,
            'resolved_at' => 'datetime',
            'agent_selected_at' => 'datetime',
            'web_search_sources' => 'array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(KnowledgeCategory::class, 'category_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    // ADR-024 #3 — this row's own pointer to what it matched at creation
    // time. The reverse direction (whose count got incremented) isn't a
    // relation, just similar_question_count on that other row.
    public function bestMatch(): BelongsTo
    {
        return $this->belongsTo(UnansweredQuestion::class, 'best_match_id');
    }

    // ADR-024 #4 — merge marker, not a 7th status value.
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(UnansweredQuestion::class, 'merged_into_id');
    }

    // The reverse direction — every row that's been merged into this one.
    public function mergedQuestions(): HasMany
    {
        return $this->hasMany(UnansweredQuestion::class, 'merged_into_id');
    }

    public function knowledgeItem(): BelongsTo
    {
        return $this->belongsTo(KnowledgeItem::class);
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
