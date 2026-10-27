<?php

namespace App\Contracts;

/**
 * ADR-090 — the OCR fallback renders PDF pages to images before a vision model
 * transcribes them. That rendering step lives behind this contract for two
 * reasons: Imagick is absent on some hosts (the Windows dev box and any PHP
 * build without the extension), and while the call was inline the page-coverage
 * behaviour could not be exercised by a test at all — which is how scanned
 * uploads shipped having never been run end to end.
 *
 * `isSupported()` exists so the caller can tell "this host cannot scan
 * documents" apart from "this document has no text". Those two used to produce
 * the same customer-facing message.
 */
interface PdfPageRenderer
{
    public function isSupported(): bool;

    /**
     * @throws \RuntimeException when the file cannot be read as a PDF
     */
    public function pageCount(string $absolutePath): int;

    /**
     * JPEG bytes for one 0-indexed page.
     *
     * @throws \RuntimeException when the page cannot be rendered
     */
    public function renderPageAsJpeg(string $absolutePath, int $pageIndex): string;
}
