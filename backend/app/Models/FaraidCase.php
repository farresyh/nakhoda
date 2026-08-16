<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * docs/adr.md ADR-049/ADR-050. Owner-scoped (FaraidController enforces
 * owner_id === auth()->id() the same way ConversationController/
 * RoleplaySessionController do) — plain OrganizationScope alone is not the
 * privacy bar here. ADR-050's draft-then-lock lifecycle: `heirs()` and the
 * estate relations below stay editable only while `snapshots()` is empty —
 * enforced in FaraidController, not here (ADR-050 #8).
 */
#[Fillable([
    'organization_id', 'owner_id', 'case_number', 'status',
    // docs/adr.md ADR-060 #5 — per-case input mode (quick | named), chosen
    // by the agent at case creation, frozen after lock.
    'mode',
    // docs/adr.md ADR-061 #3 — Munasakhat chain links (PRD-faraid.md §20.2).
    'parent_case_id', 'origin_entitlement_id', 'origin_snapshot_id', 'death_sequence',
    'deceased_gender', 'rule_profile_key', 'net_estate_sen',
    'wasiat_amount_sen', 'wasiat_validation_status', 'wasiat_beneficiary_is_heir', 'wasiat_heirs_consented',
    'harta_sepencarian_claim_status', 'harta_sepencarian_confirmed_amount_sen', 'harta_sepencarian_reference',
    'net_estate_status',
    // docs/adr.md ADR-058 — VERIFIED_INTERNAL reviewer workflow.
    'reviewed_by', 'reviewed_at', 'review_note',
])]
class FaraidCase extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $appends = ['reviewed_by_name'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * docs/adr.md ADR-058 — the leader who verified the case (VERIFIED_INTERNAL).
     * Null until the case is verified; reset on re-lock (FaraidController::lock()).
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Flat convenience field for the frontend (reviewer name alongside the
     * reviewed_by FK). Null when not verified or the relation isn't loaded —
     * controllers eager-load `reviewer:id,name`.
     */
    protected function getReviewedByNameAttribute(): ?string
    {
        return $this->reviewer?->name;
    }

    public function heirs(): HasMany
    {
        return $this->hasMany(FaraidCaseHeir::class, 'case_id');
    }

    /**
     * docs/adr.md ADR-061 #3 — Munasakhat chain: the case whose frozen
     * entitlement became this case's INHERITED_ENTITLEMENT asset. Null for a
     * root case (death_sequence 1).
     */
    public function parentCase(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_case_id');
    }

    /**
     * docs/adr.md ADR-061 #10 — the natural chain direction: every child case
     * this case spawned (A → B → C …). Deleting a parent with children is
     * blocked in the controller (ADR-061 #12).
     */
    public function childCases(): HasMany
    {
        return $this->hasMany(self::class, 'parent_case_id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(FaraidSettlement::class, 'case_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(FaraidAsset::class, 'case_id');
    }

    public function obligations(): HasMany
    {
        return $this->hasMany(FaraidObligation::class, 'case_id');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(FaraidCalculationSnapshot::class, 'case_id');
    }

    public function latestSnapshot(): ?FaraidCalculationSnapshot
    {
        return $this->snapshots()->latest('id')->first();
    }

    /**
     * ADR-050 #8 — heir composition and (implicitly, same reasoning) the
     * case-level identity fields freeze once a snapshot exists. Estate line
     * items and wasiat/harta-sepencarian facts stay editable (that's the
     * whole point of re-lock, ADR-050 #7).
     */
    public function isLocked(): bool
    {
        return $this->snapshots()->exists();
    }
}
