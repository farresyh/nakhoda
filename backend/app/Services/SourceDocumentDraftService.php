<?php

namespace App\Services;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\SourceDocument;
use Illuminate\Support\Facades\DB;

/**
 * Creates the one draft knowledge_item a source document produces
 * (docs/adr.md ADR-022 #3), the moment extracted_text is available — never
 * waits on the Next.js AI-suggestion step (ADR-022 #5), so DOC-3 (Mandatory)
 * never depends on DOC-4 (Important) succeeding.
 *
 * Called from two places that don't share an authenticated request context
 * the same way: the paste path (synchronous, inside a leader's request) and
 * ExtractSourceDocumentText (queued job, no auth() user) — so every field
 * that BelongsToOrganization would otherwise auto-fill from auth() is set
 * explicitly here from the SourceDocument instead.
 *
 * Deliberately leaves $document->status as 'extracted', not 'completed' —
 * 'completed' means the draft has been AI-enriched (ADR-022 #5), which
 * KnowledgeItemController::update() stamps once that Next.js round-trip
 * lands, not this service.
 */
class SourceDocumentDraftService
{
    public function createDraft(SourceDocument $document): KnowledgeItem
    {
        return DB::transaction(function () use ($document) {
            $item = KnowledgeItem::create([
                'organization_id' => $document->organization_id,
                'title' => $document->original_filename ?? 'Pasted content — '.$document->created_at->format('Y-m-d H:i'),
                'source_document_id' => $document->id,
                'status' => 'draft',
                'created_by' => $document->uploaded_by,
            ]);

            KnowledgeVersion::create([
                'organization_id' => $document->organization_id,
                'knowledge_item_id' => $item->id,
                'version_number' => 1,
                'approved_content' => $document->extracted_text,
                'creation_method' => 'document_upload',
                'created_by' => $document->uploaded_by,
            ]);

            return $item;
        });
    }
}
