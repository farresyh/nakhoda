<?php

namespace Tests\Feature;

use App\Jobs\ExtractSourceDocumentText;
use App\Models\Organization;
use App\Models\SourceDocument;
use App\Models\User;
use App\Services\DocumentTextExtractor;
use App\Services\SourceDocumentDraftService;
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
        // same as a scanned/image-only PDF: no extractable text, no LLM call.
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

        (new ExtractSourceDocumentText($document))->handle(
            app(DocumentTextExtractor::class),
            app(SourceDocumentDraftService::class),
        );

        $document->refresh();
        $this->assertSame('failed', $document->status);
        $this->assertNotNull($document->error_message);
        $this->assertDatabaseMissing('knowledge_items', ['source_document_id' => $document->id]);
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
}
