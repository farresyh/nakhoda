<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Product;
use App\Models\SourceDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SharedKnowledgeResponseTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $reader;

    private User $outsider;

    private Organization $ownerAgency;

    protected function setUp(): void
    {
        parent::setUp();
        $group = KnowledgeSharingGroup::factory()->create();
        $this->ownerAgency = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $readerAgency = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $this->owner = $this->member($this->ownerAgency->id);
        $this->reader = $this->member($readerAgency->id);
        $this->outsider = $this->member(Organization::factory()->create()->id);
    }

    private function member(int $orgId, string $role = 'leader'): User
    {
        return User::factory()->create(['organization_id' => $orgId, 'role' => $role, 'status' => 'active']);
    }

    private function publishedWithPending(): array
    {
        $orgId = $this->ownerAgency->id;
        $doc = SourceDocument::factory()->create(['organization_id' => $orgId, 'uploaded_by' => $this->owner->id]);
        $chat = Conversation::factory()->create(['organization_id' => $orgId, 'agent_id' => $this->owner->id, 'mode' => 'knowledge_builder']);
        $item = KnowledgeItem::factory()->create([
            'organization_id' => $orgId, 'created_by' => $this->owner->id,
            'title' => 'Fictional benefit', 'source_document_id' => $doc->id, 'status' => 'published',
        ]);
        $fields = ['organization_id' => $orgId, 'knowledge_item_id' => $item->id, 'created_by' => $this->owner->id];
        $current = KnowledgeVersion::factory()->create($fields + [
            'version_number' => 1, 'approved_content' => 'Published fictional terms.',
            'customer_response_example' => 'Published example.', 'question_variations' => 'Published question?',
            'language' => 'en', 'creation_method' => 'ai_knowledge_builder', 'source_conversation_id' => $chat->id,
            'approved_at' => now(), 'approved_by' => $this->owner->id,
        ]);
        $item->update(['current_version_id' => $current->id]);
        $draft = KnowledgeVersion::factory()->create($fields + [
            'version_number' => 2, 'approved_content' => 'Draft interpretation.',
            'language' => 'ms', 'creation_method' => 'manual',
        ]);

        return [$item, $current, $draft];
    }

    private function assertFields(array $keys, array $row): void
    {
        $this->assertEqualsCanonicalizing($keys, array_keys($row));
    }

    private function assertOrigin(array $origin): void
    {
        $this->assertFields(['id', 'display_name'], $origin);
        $this->assertSame($this->ownerAgency->id, $origin['id']);
        $this->assertSame($this->ownerAgency->display_name, $origin['display_name']);
    }

    public function test_partner_list_and_detail_share_only_content_and_display_attribution(): void
    {
        [$item, $current, $draft] = $this->publishedWithPending();
        $path = "/api/leader/knowledge-items/{$item->id}";
        $list = $this->actingAs($this->reader)->getJson('/api/leader/knowledge-items')
            ->assertOk()->assertJsonPath('knowledge_items.total', 1)->json('knowledge_items.data.0');
        $response = $this->getJson($path)->assertOk()->assertJsonPath('pending_version', null)->assertJsonPath('preview_revision', null);
        foreach ([$list, $response->json('knowledge_item')] as $row) {
            $this->assertFields(['id', 'organization_id', 'title', 'category_id', 'product_id', 'status', 'current_version_id', 'created_at', 'updated_at', 'organization', 'category', 'product', 'current_version', 'source_document_id'], $row);
            $this->assertOrigin($row['organization']);
            $this->assertNull($row['source_document_id']);
            $version = $row['current_version'];
            $this->assertFields(['id', 'knowledge_item_id', 'version_number', 'approved_content', 'renewal_receipt_days', 'language', 'tags', 'question_variations', 'customer_response_example', 'is_official_fact', 'creation_method', 'effective_date', 'created_at', 'source_conversation_id'], $version);
            $this->assertNull($version['source_conversation_id']);
            $this->assertSame($current->id, $version['id']);
            $this->assertSame('Published fictional terms.', $version['approved_content']);
            $this->assertSame('Published example.', $version['customer_response_example']);
            $this->assertSame('Published question?', $version['question_variations']);
            $this->assertSame($version, $response->json('latest_version'));
        }

        $this->actingAs($this->owner)->getJson($path)->assertOk()
            ->assertJsonPath('knowledge_item.source_document_id', $item->source_document_id)
            ->assertJsonPath('knowledge_item.current_version.source_conversation_id', $current->source_conversation_id)
            ->assertJsonPath('pending_version.id', $draft->id)->assertJsonPath('latest_version.id', $draft->id)
            ->assertJsonPath('preview_revision', fn ($revision) => is_string($revision) && $revision !== '');
        $this->actingAs($this->outsider)->getJson($path)->assertNotFound();
        $this->getJson('/api/leader/knowledge-items')->assertOk()->assertJsonCount(0, 'knowledge_items.data');
    }

    public function test_library_filters_match_the_visible_version_not_sibling_draft_or_private_origin(): void
    {
        [$item] = $this->publishedWithPending();
        $path = '/api/leader/knowledge-items?';
        $counts = function (string $query, int $count) use ($path) {
            $this->getJson($path.$query)->assertOk()->assertJsonPath('knowledge_items.total', $count);
        };

        $this->actingAs($this->reader);
        $counts('language=en&source_type=ai_knowledge_builder', 1);
        $counts('language=ms', 0);
        $counts('source_type=manual', 0);
        $counts('source_document_id='.$item->source_document_id, 0);
        $this->actingAs($this->owner);
        $counts('language=ms&source_type=manual', 1);
        $counts('language=en', 0);
        $counts('language=ms&source_type=ai_knowledge_builder', 0);
        $counts('source_document_id='.$item->source_document_id, 1);
    }

    public function test_catalog_and_reorder_have_the_same_display_only_origin_in_each_role(): void
    {
        $product = Product::factory()->create(['organization_id' => $this->ownerAgency->id, 'status' => 'active']);
        $category = KnowledgeCategory::factory()->create(['organization_id' => $this->ownerAgency->id, 'status' => 'active']);
        $ownCategory = KnowledgeCategory::factory()->create(['organization_id' => $this->reader->organization_id, 'status' => 'active']);
        $agent = $this->member($this->reader->organization_id, 'agent');

        foreach ([[$agent, '/api/products'], [$this->reader, '/api/leader/products']] as [$actor, $path]) {
            $row = $this->actingAs($actor)->getJson($path)->assertOk()->json('products.0');
            $this->assertSame($product->id, $row['id']);
            $this->assertFields(['id', 'organization_id', 'name', 'provider_reference', 'product_code', 'description', 'effective_date', 'status', 'organization'], $row);
            $this->assertOrigin($row['organization']);
        }
        $path = '/api/leader/knowledge-categories';
        foreach ([$this->getJson($path), $this->postJson($path.'/reorder', ['ordered_ids' => [$ownCategory->id]])] as $response) {
            $categories = collect($response->assertOk()->json('knowledge_categories'));
            $this->assertCount(2, $categories);
            $row = $categories->firstWhere('id', $category->id);
            $this->assertFields(['id', 'organization_id', 'name', 'description', 'sort_order', 'status', 'organization'], $row);
            $this->assertOrigin($row['organization']);
        }
    }
}
