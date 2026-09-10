<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * DOC-3/DOC-7 (docs/prd.md §8.8) — one row per uploaded/pasted document.
 * status progresses pending -> processing -> extracted -> completed, or to
 * failed at any point before extracted (docs/adr.md ADR-022 #1/#3). The Tier
 * 1 (traditional extraction) Laravel job never calls an LLM; Tier 2
 * (AI-suggestion) happens in Next.js per ADR-004/ADR-022 #5, which is why
 * there's no completion-related field here.
 */
#[Fillable([
    'organization_id', 'uploaded_by', 'source_type', 'original_filename',
    'file_path', 'mime_type', 'size', 'status', 'error_message', 'extracted_text',
])]
class SourceDocument extends Model
{
    use BelongsToOrganization, HasFactory;

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function knowledgeItem(): HasOne
    {
        return $this->hasOne(KnowledgeItem::class);
    }

    public function knowledgeItems(): HasMany
    {
        return $this->hasMany(KnowledgeItem::class);
    }
}
