<?php

namespace App\Jobs;

use App\Models\SourceDocument;
use App\Services\DocumentTextExtractor;
use App\Services\SourceDocumentDraftService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/**
 * Tier 1 of document ingestion (docs/adr.md ADR-022 #1) — traditional
 * parsing only, no LLM call ever happens here (that's Tier 2, in Next.js,
 * per ADR-004/ADR-022 #5). Runs with no authenticated user, so
 * SourceDocumentDraftService is handed explicit organization_id/created_by
 * rather than relying on the auth()-based auto-fill hooks.
 */
class ExtractSourceDocumentText implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly SourceDocument $sourceDocument) {}

    public function handle(DocumentTextExtractor $extractor, SourceDocumentDraftService $draftService): void
    {
        $document = $this->sourceDocument;
        $document->update(['status' => 'processing']);

        $absolutePath = Storage::disk('local')->path($document->file_path);
        $text = $extractor->extract($absolutePath, $document->mime_type);

        if ($text === null) {
            $document->update([
                'status' => 'failed',
                'error_message' => "Couldn't find any extractable text in this file — if it's a scanned/image PDF, try pasting the content as text instead.",
            ]);

            return;
        }

        $document->update(['status' => 'extracted', 'extracted_text' => $text]);
        $draftService->createDraft($document);
    }
}
