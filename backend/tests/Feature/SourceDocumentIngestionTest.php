<?php

namespace Tests\Feature;

use App\Exceptions\OcrUnavailableException;
use App\Jobs\ExtractSourceDocumentText;
use App\Models\Organization;
use App\Models\SourceDocument;
use App\Models\User;
use App\Services\DocumentTextExtractor;
use App\Services\SourceDocumentDraftService;
use App\Support\OcrExtraction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SourceDocumentIngestionTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    public function test_pasting_text_creates_a_source_document_and_a_draft_knowledge_item_synchronously(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $response = $this->actingAs($leader)->postJson('/api/leader/source-documents/paste', [
            'text' => 'Claims are processed within 14 working days.',
            'label' => 'Claims SOP notes',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('source_document.status', 'extracted');
        $response->assertJsonPath('source_document.source_type', 'paste');
        $response->assertJsonPath('knowledge_item.title', 'Claims SOP notes');
        $response->assertJsonPath('knowledge_item.status', 'draft');

        $this->assertDatabaseHas('knowledge_versions', [
            'knowledge_item_id' => $response->json('knowledge_item.id'),
            'approved_content' => 'Claims are processed within 14 working days.',
            'creation_method' => 'document_upload',
        ]);
    }

    public function test_uploading_a_file_dispatches_the_extraction_job_and_never_calls_an_llm_here(): void
    {
        Queue::fake();
        Storage::fake('local');

        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $file = UploadedFile::fake()->createWithContent('policy.txt', 'Some policy text.');

        $response = $this->actingAs($leader)->postJson('/api/leader/source-documents/upload', [
            'file' => $file,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('source_document.status', 'pending');
        $response->assertJsonPath('source_document.original_filename', 'policy.txt');

        Queue::assertPushed(ExtractSourceDocumentText::class);
    }

    public function test_extraction_job_creates_a_draft_from_a_text_file_without_ai(): void
    {
        Storage::fake('local');
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $path = Storage::disk('local')->putFileAs(
            'source-documents/'.$organization->id,
            UploadedFile::fake()->createWithContent('policy.txt', 'Some policy text.'),
            'policy.txt'
        );

        $document = SourceDocument::create([
            'organization_id' => $organization->id,
            'uploaded_by' => $leader->id,
            'source_type' => 'upload',
            'original_filename' => 'policy.txt',
            'file_path' => $path,
            'mime_type' => 'text/plain',
            'size' => 18,
            'status' => 'pending',
        ]);

        (new ExtractSourceDocumentText($document))->handle(
            app(DocumentTextExtractor::class),
            app(SourceDocumentDraftService::class),
            app(\App\Services\OpenAiVisionOcrService::class),
        );

        $document->refresh();
        $this->assertSame('extracted', $document->status);
        $this->assertSame('Some policy text.', $document->extracted_text);

        $this->assertDatabaseHas('knowledge_items', [
            'source_document_id' => $document->id,
            'title' => 'policy.txt',
            'status' => 'draft',
        ]);
    }

    public function test_extraction_job_marks_document_failed_when_no_text_can_be_extracted(): void
    {
        Storage::fake('local');
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        // Not a real PDF — parsing it throws, which the extractor treats the
        // same as a scanned/image-only PDF: no text layer, so OCR runs next.
        $path = Storage::disk('local')->putFileAs(
            'source-documents/'.$organization->id,
            UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-not-a-real-pdf'),
            'scan.pdf'
        );

        $document = SourceDocument::create([
            'organization_id' => $organization->id,
            'uploaded_by' => $leader->id,
            'source_type' => 'upload',
            'original_filename' => 'scan.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'size' => 20,
            'status' => 'pending',
        ]);

        $mockOcr = \Mockery::mock(\App\Services\OpenAiVisionOcrService::class);
        $mockOcr->shouldReceive('extractText')->once()->andReturn(new OcrExtraction(null, 0, 0));

        (new ExtractSourceDocumentText($document))->handle(
            app(DocumentTextExtractor::class),
            app(SourceDocumentDraftService::class),
            $mockOcr,
        );

        $document->refresh();
        $this->assertSame('failed', $document->status);
        $this->assertStringContainsString('Couldn\'t find any extractable text', $document->error_message);
        $this->assertDatabaseMissing('knowledge_items', ['source_document_id' => $document->id]);
    }

    public function test_extraction_job_reports_scanning_unavailable_instead_of_blaming_the_file(): void
    {
        Storage::fake('local');
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $path = Storage::disk('local')->putFileAs(
            'source-documents/'.$organization->id,
            UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-not-a-real-pdf'),
            'scan.pdf'
        );

        $document = SourceDocument::create([
            'organization_id' => $organization->id,
            'uploaded_by' => $leader->id,
            'source_type' => 'upload',
            'original_filename' => 'scan.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'size' => 20,
            'status' => 'pending',
        ]);

        $mockOcr = \Mockery::mock(\App\Services\OpenAiVisionOcrService::class);
        $mockOcr->shouldReceive('extractText')->once()->andThrow(OcrUnavailableException::rendererMissing());

        (new ExtractSourceDocumentText($document))->handle(
            app(DocumentTextExtractor::class),
            app(SourceDocumentDraftService::class),
            $mockOcr,
        );

        $document->refresh();
        $this->assertSame('failed', $document->status);
        // The distinction that matters: this is not the leader's document.
        $this->assertStringContainsString('temporarily unavailable', $document->error_message);
        $this->assertStringNotContainsString('try pasting the content as text', $document->error_message);
    }

    public function test_extraction_job_records_partial_ocr_coverage_on_the_document(): void
    {
        Storage::fake('local');
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $path = Storage::disk('local')->putFileAs(
            'source-documents/'.$organization->id,
            UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-not-a-real-pdf'),
            'scan.pdf'
        );

        $document = SourceDocument::create([
            'organization_id' => $organization->id,
            'uploaded_by' => $leader->id,
            'source_type' => 'upload',
            'original_filename' => 'scan.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'size' => 20,
            'status' => 'pending',
        ]);

        $mockOcr = \Mockery::mock(\App\Services\OpenAiVisionOcrService::class);
        $mockOcr->shouldReceive('extractText')->once()->andReturn(
            new OcrExtraction("--- Page 1 ---\nPartial scan text.", 2, 5)
        );

        (new ExtractSourceDocumentText($document))->handle(
            app(DocumentTextExtractor::class),
            app(SourceDocumentDraftService::class),
            $mockOcr,
        );

        $document->refresh();
        $this->assertSame('extracted', $document->status);
        $this->assertStringContainsString('Partial scan text.', $document->extracted_text);
        $this->assertStringContainsString('Only 2 of 5 pages were read', $document->error_message);
        $this->assertDatabaseHas('knowledge_items', ['source_document_id' => $document->id]);
    }

    public function test_extraction_job_uses_ocr_fallback_when_pdf_text_extractor_returns_null(): void
    {
        Storage::fake('local');
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $path = Storage::disk('local')->putFileAs(
            'source-documents/'.$organization->id,
            UploadedFile::fake()->create('scanned.pdf', 50, 'application/pdf'),
            'scanned.pdf'
        );

        $document = SourceDocument::create([
            'organization_id' => $organization->id,
            'uploaded_by' => $leader->id,
            'source_type' => 'upload',
            'original_filename' => 'scanned.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'size' => 50,
            'status' => 'pending',
        ]);

        $mockExtractor = \Mockery::mock(\App\Services\DocumentTextExtractor::class);
        $mockExtractor->shouldReceive('extract')->once()->andReturnNull();

        $mockOcr = \Mockery::mock(\App\Services\OpenAiVisionOcrService::class);
        $mockOcr->shouldReceive('extractText')->once()->andReturn(
            new OcrExtraction("--- Page 1 ---\nScanned OCR text extracted via vision.", 1, 1)
        );

        (new ExtractSourceDocumentText($document))->handle(
            $mockExtractor,
            app(SourceDocumentDraftService::class),
            $mockOcr,
        );

        $document->refresh();
        $this->assertSame('extracted', $document->status);
        $this->assertStringContainsString('Scanned OCR text', $document->extracted_text);
        $this->assertDatabaseHas('knowledge_items', [
            'source_document_id' => $document->id,
            'title' => 'scanned.pdf',
            'status' => 'draft',
        ]);
    }

    public function test_retry_resets_a_failed_document_and_redispatches_the_job(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $document = SourceDocument::factory()->create([
            'organization_id' => $organization->id,
            'uploaded_by' => $leader->id,
            'status' => 'failed',
            'error_message' => 'No extractable text.',
        ]);

        $response = $this->actingAs($leader)->postJson("/api/leader/source-documents/{$document->id}/retry");

        $response->assertOk();
        $response->assertJsonPath('source_document.status', 'pending');
        $this->assertNull($response->json('source_document.error_message'));
        Queue::assertPushed(ExtractSourceDocumentText::class);
    }

    public function test_organization_isolation_on_source_documents_index(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);

        SourceDocument::factory()->create(['organization_id' => $orgA->id, 'uploaded_by' => $leaderA->id]);
        SourceDocument::factory()->create(['organization_id' => $orgB->id, 'uploaded_by' => $this->leader($orgB)->id]);

        $response = $this->actingAs($leaderA)->getJson('/api/leader/source-documents');

        $response->assertOk();
        $this->assertCount(1, $response->json('source_documents.data'));
    }

    public function test_source_document_has_many_knowledge_items_and_counts_them(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $document = SourceDocument::factory()->create([
            'organization_id' => $org->id,
            'uploaded_by' => $leader->id,
            'status' => 'completed',
        ]);

        \App\Models\KnowledgeItem::factory()->create([
            'organization_id' => $org->id,
            'source_document_id' => $document->id,
            'title' => 'Topic 1 - Benefits',
        ]);
        \App\Models\KnowledgeItem::factory()->create([
            'organization_id' => $org->id,
            'source_document_id' => $document->id,
            'title' => 'Topic 2 - Exclusions',
        ]);

        $this->assertCount(2, $document->fresh()->knowledgeItems);

        $response = $this->actingAs($leader)->getJson('/api/leader/source-documents');
        $response->assertOk();
        $response->assertJsonPath('source_documents.data.0.knowledge_items_count', 2);

        $showRes = $this->actingAs($leader)->getJson("/api/leader/source-documents/{$document->id}");
        $showRes->assertOk();
        $showRes->assertJsonPath('source_document.knowledge_items_count', 2);
    }

    public function test_knowledge_items_can_be_filtered_by_source_document_id(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $docA = SourceDocument::factory()->create(['organization_id' => $org->id, 'uploaded_by' => $leader->id]);
        $docB = SourceDocument::factory()->create(['organization_id' => $org->id, 'uploaded_by' => $leader->id]);

        $itemA = \App\Models\KnowledgeItem::factory()->create([
            'organization_id' => $org->id,
            'source_document_id' => $docA->id,
            'title' => 'From Doc A',
        ]);
        \App\Models\KnowledgeItem::factory()->create([
            'organization_id' => $org->id,
            'source_document_id' => $docB->id,
            'title' => 'From Doc B',
        ]);

        $response = $this->actingAs($leader)->getJson("/api/leader/knowledge-items?source_document_id={$docA->id}");
        $response->assertOk();
        $response->assertJsonCount(1, 'knowledge_items.data');
        $response->assertJsonPath('knowledge_items.data.0.id', $itemA->id);
    }

    public function test_leader_can_store_knowledge_item_with_source_document_id(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $document = SourceDocument::factory()->create(['organization_id' => $org->id, 'uploaded_by' => $leader->id]);

        $response = $this->actingAs($leader)->postJson('/api/leader/knowledge-items', [
            'title' => 'Topic 2 of Document',
            'approved_content' => 'Content of topic 2.',
            'creation_method' => 'document_upload',
            'source_document_id' => $document->id,
        ]);

        $response->assertCreated();
        $this->assertSame($document->id, $response->json('knowledge_item.source_document_id'));
        $this->assertDatabaseHas('knowledge_items', [
            'id' => $response->json('knowledge_item.id'),
            'source_document_id' => $document->id,
        ]);
    }
}
