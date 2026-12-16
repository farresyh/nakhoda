<?php

namespace App\Support;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;

final class SavedDraftPreview
{
    public const MAX_CONTENT_CHARS = 12000;

    /** The editor and read-only preview must identify exactly the same snapshot. */
    public static function revision(KnowledgeItem $item, ?KnowledgeVersion $version): ?string
    {
        if (! $version || $item->status === 'archived' || $version->approved_at !== null
            || $version->renewal_receipt_days !== null || $version->organization_id !== $item->organization_id
            || $version->knowledge_item_id !== $item->id || $version->id === $item->current_version_id) {
            return null;
        }

        // Timestamps alone are insufficient: two in-place saves may share a second.
        return hash('sha256', json_encode([
            $item->only(['id', 'organization_id', 'title', 'status', 'current_version_id', 'product_id', 'category_id']),
            $version->only(['id', 'version_number', 'approved_content', 'is_official_fact', 'language',
                'question_variations', 'customer_response_example', 'tags', 'effective_date']),
        ], JSON_THROW_ON_ERROR));
    }
}
