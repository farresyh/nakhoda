<?php

namespace Tests\Feature;

use App\Models\KnowledgeItem;
use App\Models\Organization;
use App\Models\SourceDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SourceDocumentModelTest extends TestCase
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

    public function test_organization_scope_filters_source_documents(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);

        SourceDocument::factory()->create(['organization_id' => $orgA->id, 'uploaded_by' => $leaderA->id]);
        SourceDocument::factory()->create(['organization_id' => $orgB->id, 'uploaded_by' => $this->leader($orgB)->id]);

        $this->actingAs($leaderA);

        $this->assertCount(1, SourceDocument::all());
    }

    public function test_creating_a_source_document_auto_fills_organization_id(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $this->actingAs($leader);

        $document = SourceDocument::create([
            'uploaded_by' => $leader->id,
            'source_type' => 'paste',
            'status' => 'pending',
        ]);

        $this->assertSame($organization->id, $document->organization_id);
    }

    public function test_paste_source_type_allows_null_file_fields(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $document = SourceDocument::create([
            'organization_id' => $organization->id,
            'uploaded_by' => $leader->id,
            'source_type' => 'paste',
            'status' => 'pending',
            'extracted_text' => 'Pasted content goes straight into extracted_text.',
        ]);

        $this->assertNull($document->original_filename);
        $this->assertNull($document->file_path);
        $this->assertSame('Pasted content goes straight into extracted_text.', $document->extracted_text);
    }

    public function test_deleting_a_source_document_nulls_out_the_knowledge_item_link_instead_of_cascading(): void
    {
        // DOC-7 — losing the source document shouldn't take the knowledge
        // item down with it (docs/adr.md ADR-022 consequence on source_document_id).
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $document = SourceDocument::factory()->create([
            'organization_id' => $organization->id,
            'uploaded_by' => $leader->id,
            'status' => 'completed',
        ]);
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => $leader->id,
            'source_document_id' => $document->id,
        ]);

        $document->delete();

        $this->assertNull($item->fresh()->source_document_id);
    }
}
