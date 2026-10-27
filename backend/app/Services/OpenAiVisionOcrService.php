<?php

namespace App\Services;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Imagick;
use Throwable;

/**
 * ADR-090: OpenAI Vision OCR Fallback for scanned/image PDFs (supersedes ADR-022 #2).
 * Converts PDF pages to JPEG via Imagick and transcribes text and markdown tables
 * via gpt-4o-mini vision API, up to $maxPages (default 30).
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

    public function extractText(string $pdfAbsolutePath, ?Organization $organization = null, int $maxPages = self::DEFAULT_MAX_PAGES): ?string
    {
        if (! class_exists(Imagick::class)) {
            Log::warning('[OpenAiVisionOcrService] Imagick is not installed or enabled.');

            return null;
        }

        $key = ($organization && $organization->llm_mode === 'byok')
            ? $organization->byok_openai_api_key_encrypted
            : config('services.openai.key');

        if (blank($key)) {
            Log::warning('[OpenAiVisionOcrService] OpenAI API key is not configured.');

            return null;
        }

        try {
            $probe = new Imagick();
            $probe->pingImage($pdfAbsolutePath);
            $totalPageCount = $probe->getNumberImages();
            $probe->clear();
            $probe->destroy();

            if ($totalPageCount === 0) {
                return null;
            }

            $pagesToProcess = min($totalPageCount, $maxPages);
            $extractedPages = [];

            for ($i = 0; $i < $pagesToProcess; $i++) {
                $imagick = new Imagick();
                $imagick->setResolution(150, 150);
                $imagick->readImage("{$pdfAbsolutePath}[{$i}]");
                $imagick->setImageFormat('jpeg');
                $imagick->setImageCompressionQuality(85);

                $blob = $imagick->getImageBlob();
                $imagick->clear();
                $imagick->destroy();

                $base64 = base64_encode($blob);
                $pageNumber = $i + 1;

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

                if ($response->successful()) {
                    $content = trim((string) $response->json('choices.0.message.content'));
                    if ($content !== '') {
                        $extractedPages[] = "--- Page {$pageNumber} ---\n".$content;
                    }

                    $usage = $response->json('usage');
                    if ($usage && $organization) {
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
                        } catch (Throwable) {
                            // Usage logging is fail-open
                        }
                    }
                } else {
                    Log::error("[OpenAiVisionOcrService] Failed on page {$pageNumber}: ".$response->body());
                }
            }

            if (empty($extractedPages)) {
                return null;
            }

            return implode("\n\n", $extractedPages);
        } catch (Throwable $e) {
            Log::error('[OpenAiVisionOcrService] OCR extraction error: '.$e->getMessage(), ['exception' => $e]);

            return null;
        }
    }
}

