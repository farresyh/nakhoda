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

    /**
     * docs/adr.md ADR-031 item B#10 — explicit retry policy rather than
     * relying on the queue connection's implicit default.
     */
    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    public function __construct(private readonly SourceDocument $sourceDocument) {}

    public function handle(DocumentTextExtractor $extractor, SourceDocumentDraftService $draftService, \App\Services\OpenAiVisionOcrService $ocrService): void
    {
        $document = $this->sourceDocument;
        $document->update(['status' => 'processing']);

        $absolutePath = Storage::disk('local')->path($document->file_path);
        $text = $extractor->extract($absolutePath, $document->mime_type);

        if ($text === null && $document->mime_type === 'application/pdf') {
            $text = $ocrService->extractText($absolutePath, $document->organization);
        }

        if ($text === null) {
            $document->update([
                'status' => 'failed',
                'error_message' => "Couldn't find any extractable text in this file — if it's an unsupported format, try pasting the content as text instead.",
            ]);

            return;
        }

        $document->update(['status' => 'extracted', 'extracted_text' => $text]);
        $draftService->createDraft($document);
    }

    /**
     * Without this, an exhausted-retry or unhandled exception (e.g. a DB
     * write rejecting malformed text) leaves the document stuck at
     * 'processing' forever — no error surfaced, no Retry button shown,
     * since the frontend only offers Retry for status=failed.
     */
    public function failed(\Throwable $exception): void
    {
        $this->sourceDocument->update([
            'status' => 'failed',
            'error_message' => 'Extraction failed unexpectedly. Try Retry — if it keeps failing, contact support.',
        ]);
    }
}
