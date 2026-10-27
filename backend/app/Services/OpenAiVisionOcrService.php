<?php

namespace App\Services;

use App\Contracts\PdfPageRenderer;
use App\Exceptions\OcrUnavailableException;
use App\Models\LlmUsageLog;
use App\Models\Organization;
use App\Support\OcrExtraction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ADR-090: OpenAI Vision OCR fallback for scanned/image PDFs (supersedes
 * ADR-022 #2). Renders PDF pages to JPEG through PdfPageRenderer and transcribes
 * text and markdown tables via gpt-4o-mini vision, up to $maxPages (default 30).
 *
 * Returns OcrExtraction rather than a string: a document read to page 30 of 45,
 * or a page whose provider call failed, is not a complete transcription and the
 * caller has to be able to say so. A caller that only needs the text reads
 * `$result->text`.
 */
class OpenAiVisionOcrService
{
    public const DEFAULT_MAX_PAGES = 30;

    /**
     * Public so the rate table's guard test can assert this label is priced —
     * a missing rate returns 0.0 silently (LlmCostEstimator), which is how
     * every OCR page went unbilled before the entry existed.
     */
    public const MODEL = 'gpt-4o-mini';

    public function __construct(private readonly PdfPageRenderer $renderer) {}

    /**
     * @throws OcrUnavailableException when this host or configuration cannot OCR at all
     */
    public function extractText(
        string $pdfAbsolutePath,
        ?Organization $organization = null,
        int $maxPages = self::DEFAULT_MAX_PAGES,
    ): OcrExtraction {
        if (! $this->renderer->isSupported()) {
            throw OcrUnavailableException::rendererMissing();
        }

        $key = ($organization && $organization->llm_mode === 'byok')
            ? $organization->byok_openai_api_key_encrypted
            : config('services.openai.key');

        if (blank($key)) {
            throw OcrUnavailableException::apiKeyMissing();
        }

        try {
            $totalPageCount = $this->renderer->pageCount($pdfAbsolutePath);
        } catch (Throwable $e) {
            Log::error('[OpenAiVisionOcrService] Could not read the PDF: '.$e->getMessage(), ['exception' => $e]);

            return new OcrExtraction(null, 0, 0);
        }

        if ($totalPageCount === 0) {
            return new OcrExtraction(null, 0, 0);
        }

        $pagesToProcess = min($totalPageCount, $maxPages);
        $extractedPages = [];
        $failedPages = [];

        for ($i = 0; $i < $pagesToProcess; $i++) {
            $pageNumber = $i + 1;

            try {
                $blob = $this->renderer->renderPageAsJpeg($pdfAbsolutePath, $i);
            } catch (Throwable $e) {
                // A page that cannot be rendered is a gap in the transcription,
                // not a reason to lose the pages that did render.
                Log::error("[OpenAiVisionOcrService] Could not render page {$pageNumber}: ".$e->getMessage());
                $failedPages[] = $pageNumber;

                continue;
            }

            $base64 = base64_encode($blob);

            $response = Http::withToken($key)
                ->timeout(60)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => self::MODEL,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'You are an accurate document OCR transcriber. Transcribe all text, headings, sections, bullet points, and tables verbatim from this document page image. Convert all financial tables, calculation schedules, and multi-column figures into valid Markdown tables with clear headers. Preserve all original terms, numbers, percentages, and currencies. Do not summarize, skip, or interpret any text.',
                        ],
                        [
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => "Transcribe page {$pageNumber} verbatim:"],
                                [
                                    'type' => 'image_url',
                                    'image_url' => [
                                        'url' => "data:image/jpeg;base64,{$base64}",
                                        'detail' => 'high',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'temperature' => 0,
                    'max_tokens' => 4096,
                ]);

            if (! $response->successful()) {
                Log::error("[OpenAiVisionOcrService] Failed on page {$pageNumber}: ".$response->status(), [
                    'body' => mb_substr($response->body(), 0, 300),
                ]);
                $failedPages[] = $pageNumber;

                continue;
            }

            $content = trim((string) $response->json('choices.0.message.content'));

            // An empty transcription is not recorded as a failure: a genuinely
            // blank page returns '', and flagging that would cry wolf on every
            // document with a title or separator page.
            if ($content !== '') {
                $extractedPages[] = "--- Page {$pageNumber} ---\n".$content;
            }

            $this->recordUsage($response->json('usage'), $organization);
        }

        $text = $extractedPages === [] ? null : implode("\n\n", $extractedPages);

        return new OcrExtraction($text, $pagesToProcess, $totalPageCount, $failedPages);
    }

    /**
     * Fail-open on purpose (a usage row must never cost a leader their document),
     * but not silent: the log line is the only way an operator learns the spend
     * report is missing rows.
     */
    private function recordUsage(?array $usage, ?Organization $organization): void
    {
        if ($usage === null || $organization === null) {
            return;
        }

        try {
            LlmUsageLog::create([
                'organization_id' => $organization->id,
                'agent_id' => null,
                'provider' => 'openai',
                'model' => self::MODEL,
                'purpose' => 'chat',
                'prompt_tokens' => $usage['prompt_tokens'] ?? 0,
                'cached_tokens' => $usage['prompt_tokens_details']['cached_tokens'] ?? 0,
                'completion_tokens' => $usage['completion_tokens'] ?? 0,
            ]);
        } catch (Throwable $e) {
            Log::warning('llm.usage_log_failed', [
                'organization_id' => $organization->id,
                'purpose' => 'chat',
                'model' => self::MODEL,
                'exception_class' => $e::class,
            ]);
        }
    }
}
