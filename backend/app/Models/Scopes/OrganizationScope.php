<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Enforces the non-negotiable tenant-isolation rule from docs/prd.md §7:
 * every query touching organisation-scoped data filters by organization_id.
 *
 * Applied automatically wherever a model uses the BelongsToOrganization trait
 * so no controller/endpoint can forget it — see docs/adr.md ADR-005's
 * rationale for why this boundary is treated as the single most
 * safety-critical rule in the whole system.
 */
class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (auth()->check() && auth()->user()->organization_id) {
            $builder->where($model->getTable().'.organization_id', auth()->user()->organization_id);
        }
    }
}
