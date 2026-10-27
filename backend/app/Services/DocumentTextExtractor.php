<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use Smalot\PdfParser\Parser as PdfParser;

/**
 * Tier 1 of document ingestion (docs/adr.md ADR-022 #1) — pure text
 * extraction, zero LLM calls, zero token cost. A PDF with no extractable
 * text (scanned/image-only, no text layer) returns null rather than an
 * empty string, which the caller treats as extraction failure (DOC-8) —
 * OCR/vision support is explicitly out of scope for Phase 3 (ADR-022 #2).
 */
class DocumentTextExtractor
{
    public function extract(string $absolutePath, string $mimeType): ?string
    {
        $text = match ($mimeType) {
            'application/pdf' => $this->extractPdf($absolutePath),
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => $this->extractDocx($absolutePath),
            'text/plain' => file_get_contents($absolutePath) ?: null,
            default => null,
        };

        $text = $text !== null ? $this->sanitizeUtf8(trim($text)) : null;

        return $text === '' ? null : $text;
    }

    /**
     * smalot/pdfparser can emit lone UTF-16 surrogate halves (from icon/emoji
     * glyphs in certain PDF fonts) re-encoded as invalid UTF-8 byte sequences
     * — Postgres' UTF8 column encoding rejects those on write. Strip them
     * rather than reject the whole extraction.
     */
    private function sanitizeUtf8(string $text): string
    {
        return @iconv('UTF-8', 'UTF-8//IGNORE', $text) ?: $text;
    }

    /**
     * Every parser exception used to be swallowed with no log at all, so a
     * corrupt DOCX and a scanned PDF both reached the leader as "no extractable
     * text" and left nothing behind for an operator. The exception class is
     * enough to act on and never carries document content.
     */
    private function extractPdf(string $absolutePath): ?string
    {
        try {
            $pdf = (new PdfParser)->parseFile($absolutePath);

            return $pdf->getText();
        } catch (\Throwable $e) {
            Log::warning('document.parse_failed', ['mime' => 'application/pdf', 'exception_class' => $e::class]);

            return null;
        }
    }

    private function extractDocx(string $absolutePath): ?string
    {
        try {
            $document = WordIOFactory::load($absolutePath);
            $text = [];

            foreach ($document->getSections() as $section) {
                foreach ($section->getElements() as $element) {
                    if (method_exists($element, 'getText')) {
                        $text[] = $element->getText();
                    }
                }
            }

            return implode("\n", $text);
        } catch (\Throwable $e) {
            Log::warning('document.parse_failed', [
                'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'exception_class' => $e::class,
            ]);

            return null;
        }
    }
}
