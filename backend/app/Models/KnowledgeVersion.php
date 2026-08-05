<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Never hard-deleted regardless of what happens to its parent KnowledgeItem
 * (ADR-021 #3) — the sole exception is a still-pending, never-published
 * version discarded via the "Discard draft changes" action (ADR-021 #2).
 */
#[Fillable([
    'organization_id', 'knowledge_item_id', 'version_number', 'approved_content',
    'language', 'tags', 'question_variations', 'customer_response_example',
    'content_type', 'creation_method', 'effective_date', 'created_by', 'approved_by', 'approved_at',
])]
class KnowledgeVersion extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'effective_date' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function knowledgeItem(): BelongsTo
    {
        return $this->belongsTo(KnowledgeItem::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Only non-empty while this version is published+current (docs/adr.md
     * ADR-023 #5) — hard-deleted the moment it stops being either.
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(KnowledgeChunk::class);
    }
}
