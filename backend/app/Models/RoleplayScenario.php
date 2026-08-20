<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\VisibleAcrossSharingGroup;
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
 *
 * docs/adr.md ADR-044 #14 — also cross-org shared via the SAME
 * knowledge_sharing_group_id as Knowledge (bundled, not a separate toggle).
 * status=active is this table's "meant to be seen by others" state (no
 * draft/publish concept, same as Product/KnowledgeCategory); AND
 * created_by must be null (applySharedConstraints() below) — a sibling
 * org must never see another org's agent-private scenario.
 *
 * docs/adr.md ADR-071 #4/#5 — creation_method/source_conversation_id mirror
 * KnowledgeVersion's own pair exactly, same audit-trail reasoning. This is
 * still no new governance concept: RoleplayScenarioController::store()
 * simply picks a different default for the existing `status` column
 * (`inactive` instead of `active`) when creation_method=ai_scenario_builder,
 * so an AI-drafted scenario isn't immediately Start-able org-wide before the
 * leader reviews it — the leader confirms it via the same Activate toggle
 * every other scenario already uses, not a new approval flow.
 */
#[Fillable([
    'organization_id', 'created_by', 'training_type_id', 'product_id',
    'title', 'customer_personality', 'difficulty', 'situation_brief', 'status',
    'creation_method', 'source_conversation_id',
])]
class RoleplayScenario extends Model
{
    use BelongsToOrganization, HasFactory, VisibleAcrossSharingGroup;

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

    protected static function sharedVisibilityStatuses(): array
    {
        return ['active'];
    }

    protected static function applySharedConstraints(Builder $query): Builder
    {
        return $query->whereNull('created_by');
    }
}
