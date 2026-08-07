<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ROLE-4/12 (docs/prd.md §8.5), docs/adr.md ADR-017, ADR-026 #7/#8.
 * created_by=null is a shared/leader-authored scenario visible to every
 * agent in the org; created_by=<agent> is private to that agent only — see
 * visibleTo() for the exact visibility rule a listing endpoint must apply.
 */
#[Fillable([
    'organization_id', 'created_by', 'training_type_id', 'product_id',
    'title', 'customer_personality', 'difficulty', 'language', 'situation_brief', 'status',
    'evaluation_method',
])]
class RoleplayScenario extends Model
{
    use BelongsToOrganization, HasFactory;

    /**
     * Named creator(), not createdBy() — Eloquent's array/JSON serializer
     * snake_cases a relation's method name, which would otherwise collide
     * with (and silently overwrite) the raw created_by FK column in API
     * responses. Ownership checks must read the plain created_by integer;
     * this relation is only for displaying the owning agent's name.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function trainingType(): BelongsTo
    {
        return $this->belongsTo(RoleplayTrainingType::class, 'training_type_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The agent-facing selection list: shared scenarios (created_by null)
     * plus this agent's own private ones — never another agent's private
     * scenario (ADR-026 #7). A leader's own audit view queries without this
     * scope instead.
     */
    public function scopeVisibleTo(Builder $query, User $agent): Builder
    {
        return $query->where(function (Builder $q) use ($agent) {
            $q->whereNull('created_by')->orWhere('created_by', $agent->id);
        });
    }
}
