<?php

namespace App\Http\Resources;

use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\Organization;
use App\Models\Product;
use App\Support\RetrievableKnowledge;

/**
 * ADR-030: membership shares released content, not the source agency's account
 * or authoring records. Only these fields cross the library's read boundary;
 * new model columns/relations cannot become part of the public contract by accident.
 */
final class SharedKnowledgeView
{
    public const ORIGIN_RELATION = 'organization:id,display_name';

    private const PRODUCT_FIELDS = [
        'id', 'organization_id', 'name', 'provider_reference', 'product_code', 'description', 'effective_date', 'status',
    ];

    private const CATEGORY_FIELDS = [
        'id', 'organization_id', 'name', 'description', 'sort_order', 'status',
    ];

    public static function product(Product $product): array
    {
        return $product->only(self::PRODUCT_FIELDS) + [
            'organization' => self::origin($product->organization),
        ];
    }

    public static function category(KnowledgeCategory $category): array
    {
        return $category->only(self::CATEGORY_FIELDS) + [
            'organization' => self::origin($category->organization),
        ];
    }

    public static function item(KnowledgeItem $item): array
    {
        return $item->only([
            'id', 'organization_id', 'title', 'category_id', 'product_id', 'status', 'current_version_id', 'created_at', 'updated_at',
        ]) + [
            'organization' => self::origin($item->organization),
            'category' => $item->category?->only(self::CATEGORY_FIELDS),
            'product' => $item->product?->only(self::PRODUCT_FIELDS),
            'current_version' => self::releasedVersion($item),
            // Source documents and builder conversations are authoring provenance, never shared.
            'source_document_id' => null,
        ];
    }

    private static function origin(?Organization $organization): ?array
    {
        return $organization?->only(['id', 'display_name']);
    }

    private static function releasedVersion(KnowledgeItem $item): ?array
    {
        $version = $item->currentVersion;
        if (! $version || ! RetrievableKnowledge::serves($item, $version)) {
            return null;
        }

        return $version->only([
            'id', 'knowledge_item_id', 'version_number', 'approved_content', 'renewal_receipt_days',
            'language', 'tags', 'question_variations', 'customer_response_example', 'is_official_fact',
            'creation_method', 'effective_date', 'created_at',
        ]) + ['source_conversation_id' => null];
    }
}
