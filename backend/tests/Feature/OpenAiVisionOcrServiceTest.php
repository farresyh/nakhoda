<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Services\OpenAiVisionOcrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAiVisionOcrServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_null_when_api_key_is_missing(): void
    {
        Config::set('services.openai.key', null);
        $service = new OpenAiVisionOcrService();

        $result = $service->extractText('/tmp/nonexistent.pdf');
        $this->assertNull($result);
    }

    public function test_returns_null_when_file_has_zero_pages(): void
    {
        Config::set('services.openai.key', 'test-key');
        $service = new OpenAiVisionOcrService();

        // If file doesn't exist or pingImage fails
        $result = $service->extractText('/tmp/definitely_not_a_valid_pdf_file.pdf');
        $this->assertNull($result);
    }
}

