<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * docs/adr.md ADR-030 — whitelisted at specific call-sites only
 * (KnowledgeItemController::index, ProductController::index,
 * KnowledgeCategoryController::index, RetrievalController::retrieve). Never
 * applied as a global scope — OrganizationScope itself stays untouched
 * (ADR-030 #9), this is an explicit opt-in query helper.
 *
 * Own org sees every row regardless of status; a sibling org in the same
 * knowledge_sharing_group only sees rows in sharedVisibilityStatuses() — the
 * "this row is meant to be seen by others" state for that table (published
 * for KnowledgeItem/KnowledgeVersion-backed content, active for
 * Product/KnowledgeCategory, which have no draft/publish concept of their
 * own).
 */
trait VisibleAcrossSharingGroup
{
    public function scopeVisibleToOrganization(Builder $query, int $organizationId): Builder
    {
        $siblingIds = Organization::sharingGroupSiblingIds($organizationId);

        return $query->withoutGlobalScope(OrganizationScope::class)->where(function (Builder $q) use ($organizationId, $siblingIds) {
            $q->where('organization_id', $organizationId);

            if (! empty($siblingIds)) {
                $q->orWhere(function (Builder $shared) use ($siblingIds) {
                    $shared->whereIn('organization_id', $siblingIds)
                        ->whereIn('status', static::sharedVisibilityStatuses());
                });
            }
        });
    }

    protected static function sharedVisibilityStatuses(): array
    {
        return ['published'];
    }
}
