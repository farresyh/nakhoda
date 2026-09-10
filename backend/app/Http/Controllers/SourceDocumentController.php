<?php

namespace App\Http\Controllers;

use App\Jobs\ExtractSourceDocumentText;
use App\Models\SourceDocument;
use App\Services\SourceDocumentDraftService;
use Illuminate\Http\Request;

/**
 * DOC-1/DOC-2/DOC-3/DOC-8 (docs/prd.md §8.8) — upload/paste entry points for
 * document ingestion. Tier 1 (extraction) only; Tier 2 (AI suggestion) is a
 * Next.js concern per docs/adr.md ADR-022 #5 and has no endpoint here beyond
 * KnowledgeItemController::update(), which the Next.js round-trip already reuses.
 */
class SourceDocumentController extends Controller
{
    private const ACCEPTED_MIME_TYPES = [
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'text/plain',
    ];

    public function index(Request $request)
    {
        $documents = SourceDocument::query()
            ->with(['knowledgeItem', 'knowledgeItems'])
            ->withCount('knowledgeItems')
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json(['source_documents' => $documents]);
    }

    public function show(SourceDocument $sourceDocument)
    {
        return response()->json([
            'source_document' => $sourceDocument->load(['knowledgeItem', 'knowledgeItems'])->loadCount('knowledgeItems'),
        ]);
    }

    public function storeUpload(Request $request)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,docx,txt', 'max:20480'],
        ]);

        $file = $data['file'];
        $mimeType = $file->getMimeType();

        abort_unless(in_array($mimeType, self::ACCEPTED_MIME_TYPES, true), 422, 'Unsupported file type.');

        $storedPath = $file->store('source-documents/'.$request->user()->organization_id, 'local');

        $document = SourceDocument::create([
            'uploaded_by' => $request->user()->id,
            'source_type' => 'upload',
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $storedPath,
            'mime_type' => $mimeType,
            'size' => $file->getSize(),
            'status' => 'pending',
        ]);

        ExtractSourceDocumentText::dispatch($document);

        return response()->json(['source_document' => $document], 201);
    }

    public function storePaste(Request $request, SourceDocumentDraftService $draftService)
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'min:1'],
            'label' => ['nullable', 'string', 'max:255'],
        ]);

        $document = SourceDocument::create([
            'uploaded_by' => $request->user()->id,
            'source_type' => 'paste',
            'original_filename' => $data['label'] ?? null,
            'status' => 'extracted',
            'extracted_text' => $data['text'],
        ]);

        $item = $draftService->createDraft($document);

        return response()->json([
            'source_document' => $document->fresh(),
            'knowledge_item' => $item,
        ], 201);
    }

    /**
     * DOC-8 — retry path for a failed upload. Only meaningful for
     * source_type=upload; a paste has no extraction step to retry.
     */
    public function retry(SourceDocument $sourceDocument)
    {
        abort_if($sourceDocument->status !== 'failed', 422, 'Only a failed document can be retried.');
        abort_if($sourceDocument->source_type !== 'upload', 422, 'Pasted text has no extraction step to retry.');

        $sourceDocument->update(['status' => 'pending', 'error_message' => null]);
        ExtractSourceDocumentText::dispatch($sourceDocument);

        return response()->json(['source_document' => $sourceDocument->fresh()]);
    }
}
