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
            $q->where($q->qualifyColumn('organization_id'), $organizationId);

            if (! empty($siblingIds)) {
                $q->orWhere(function (Builder $shared) use ($siblingIds) {
                    static::applySharedConstraints(
                        $shared->whereIn($shared->qualifyColumn('organization_id'), $siblingIds)
                            ->whereIn($shared->qualifyColumn('status'), static::sharedVisibilityStatuses())
                    );
                });
            }
        });
    }

    protected static function sharedVisibilityStatuses(): array
    {
        return ['published'];
    }

    /**
     * docs/adr.md ADR-044 #14 — hook for a table whose "meant to be seen by
     * others" rule needs more than a status check. Applied ONLY to the
     * sibling-org branch, never to own-org rows (own org always sees
     * everything regardless, per this trait's own docblock above).
     * Overridden by RoleplayScenario to also exclude agent-private rows
     * (created_by set) — a sibling org must never see another org's
     * agent's private scenario, even if status=active.
     */
    protected static function applySharedConstraints(Builder $query): Builder
    {
        return $query;
    }
}
