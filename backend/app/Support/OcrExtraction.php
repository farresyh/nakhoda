<?php

namespace App\Support;

/**
 * What one OCR pass actually covered.
 *
 * The service used to return a bare string, so a 45-page document read to page
 * 30 — or a page whose provider call failed — arrived at the job indistinguishable
 * from a complete transcription. The leader then reviewed and published a draft
 * with invisible gaps. Coverage travels with the text so the job can say so.
 */
final readonly class OcrExtraction
{
    /**
     * @param  int  $pagesProcessed  pages this pass actually sent to the provider
     * @param  int  $pagesTotal  pages the document has
     * @param  array<int, int>  $failedPages  1-indexed pages that produced no transcription
     */
    public function __construct(
        public ?string $text,
        public int $pagesProcessed,
        public int $pagesTotal,
        public array $failedPages = [],
    ) {}

    public function isTruncated(): bool
    {
        return $this->pagesProcessed < $this->pagesTotal;
    }

    public function hasGaps(): bool
    {
        return $this->isTruncated() || $this->failedPages !== [];
    }

    /**
     * The customer-facing note. Wording lives here so the job and its tests read
     * the same sentence the leader sees, and so a wording change is one edit.
     */
    public function note(): string
    {
        $parts = [];

        if ($this->isTruncated()) {
            $firstSkipped = $this->pagesProcessed + 1;
            $parts[] = "Only {$this->pagesProcessed} of {$this->pagesTotal} pages were read — pages "
                ."{$firstSkipped}-{$this->pagesTotal} were not scanned.";
        }

        if ($this->failedPages !== []) {
            $pages = implode(', ', $this->failedPages);
            $parts[] = count($this->failedPages) === 1
                ? "Page {$pages} could not be transcribed."
                : "Pages {$pages} could not be transcribed.";
        }

        $parts[] = 'Review this draft before publishing.';

        return implode(' ', $parts);
    }
}
