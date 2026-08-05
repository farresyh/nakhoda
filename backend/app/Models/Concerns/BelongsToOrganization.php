<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Use on every model that carries organization_id. Auto-scopes all queries to
 * the authenticated user's organization and auto-fills organization_id on
 * create. Bypass explicitly with ::withoutGlobalScope(OrganizationScope::class)
 * for the rare legitimate cross-org case (e.g. a platform-level admin tool) —
 * never bypass it to work around a bug.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function ($model) {
            if (! $model->organization_id && auth()->check()) {
                $model->organization_id = auth()->user()->organization_id;
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
