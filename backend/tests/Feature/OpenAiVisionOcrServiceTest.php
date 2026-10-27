<?php

namespace Tests\Feature;

use App\Contracts\PdfPageRenderer;
use App\Exceptions\OcrUnavailableException;
use App\Models\Organization;
use App\Services\OpenAiVisionOcrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * ADR-090 — the OCR fallback. Imagick is absent on this dev box, which is why
 * rendering sits behind PdfPageRenderer: without that seam none of the coverage
 * behaviour below could be exercised anywhere but production.
 */
class OpenAiVisionOcrServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, int>  $unrenderable  1-indexed pages that fail to render
     */
    private function renderer(int $pages, array $unrenderable = [], bool $supported = true): PdfPageRenderer
    {
        return new class($pages, $unrenderable, $supported) implements PdfPageRenderer
        {
            public function __construct(
                private readonly int $pages,
                private readonly array $unrenderable,
                private readonly bool $supported,
            ) {}

            public function isSupported(): bool
            {
                return $this->supported;
            }

            public function pageCount(string $absolutePath): int
            {
                return $this->pages;
            }

            public function renderPageAsJpeg(string $absolutePath, int $pageIndex): string
            {
                if (in_array($pageIndex + 1, $this->unrenderable, true)) {
                    throw new RuntimeException("cannot render page {$pageIndex}");
                }

                return 'jpeg-bytes-'.$pageIndex;
            }
        };
    }

    private function service(int $pages, array $unrenderable = [], bool $supported = true): OpenAiVisionOcrService
    {
        return new OpenAiVisionOcrService($this->renderer($pages, $unrenderable, $supported));
    }

    public function test_it_throws_when_the_host_cannot_render_pages(): void
    {
        Config::set('services.openai.key', 'test-key');

        try {
            $this->service(3, [], supported: false)->extractText('/tmp/x.pdf');
            $this->fail('a host without the renderer must not report "no text"');
        } catch (OcrUnavailableException $e) {
            $this->assertSame('imagick_missing', $e->reason);
        }
    }

    public function test_it_throws_when_no_api_key_is_configured(): void
    {
        Config::set('services.openai.key', null);

        try {
            $this->service(3)->extractText('/tmp/x.pdf');
            $this->fail('a missing key must not look like an unreadable document');
        } catch (OcrUnavailableException $e) {
            $this->assertSame('api_key_missing', $e->reason);
        }
    }

    public function test_it_reports_a_document_truncated_at_the_page_cap(): void
    {
        Config::set('services.openai.key', 'test-key');
        Http::fake(['api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'Policy text.']]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5],
        ])]);

        $result = $this->service(45)->extractText('/tmp/x.pdf', null, 30);

        $this->assertSame(30, $result->pagesProcessed);
        $this->assertSame(45, $result->pagesTotal);
        $this->assertTrue($result->isTruncated());
        $this->assertStringContainsString('Only 30 of 45 pages were read', $result->note());
        $this->assertStringContainsString('--- Page 1 ---', $result->text);
    }

    public function test_a_page_that_fails_at_the_provider_is_reported_not_dropped(): void
    {
        Config::set('services.openai.key', 'test-key');
        Http::fakeSequence()
            ->push(['choices' => [['message' => ['content' => 'First page.']]]], 200)
            ->push(['error' => ['message' => 'overloaded']], 500)
            ->push(['choices' => [['message' => ['content' => 'Third page.']]]], 200);

        $result = $this->service(3)->extractText('/tmp/x.pdf');

        $this->assertSame([2], $result->failedPages);
        $this->assertTrue($result->hasGaps());
        $this->assertStringContainsString('Page 2 could not be transcribed', $result->note());
        $this->assertStringContainsString('First page.', $result->text);
        $this->assertStringContainsString('Third page.', $result->text);
    }

    public function test_a_page_that_cannot_be_rendered_is_counted_without_losing_the_rest(): void
    {
        Config::set('services.openai.key', 'test-key');
        Http::fake(['api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'Readable page.']]],
        ])]);

        $result = $this->service(2, [1])->extractText('/tmp/x.pdf');

        $this->assertSame([1], $result->failedPages);
        $this->assertStringContainsString('Readable page.', $result->text);
    }

    public function test_a_document_with_no_pages_yields_no_text_and_no_gaps(): void
    {
        Config::set('services.openai.key', 'test-key');

        $result = $this->service(0)->extractText('/tmp/x.pdf');

        $this->assertNull($result->text);
        $this->assertSame(0, $result->pagesTotal);
        $this->assertFalse($result->hasGaps());
    }

    public function test_a_complete_document_reports_no_gaps(): void
    {
        Config::set('services.openai.key', 'test-key');
        Http::fake(['api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'Only page.']]],
            'usage' => ['prompt_tokens' => 4, 'completion_tokens' => 2],
        ])]);

        $result = $this->service(1)->extractText('/tmp/x.pdf', Organization::factory()->create());

        $this->assertFalse($result->hasGaps());
        $this->assertSame(1, $result->pagesProcessed);
    }
}
