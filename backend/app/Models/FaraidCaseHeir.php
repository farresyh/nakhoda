<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-049 #9 / ADR-060 #6. No organization_id of its own —
 * reached only through its owning FaraidCase (already org/owner-scoped),
 * same shape as RoleplayMessage under RoleplaySession.
 *
 * Two row shapes share this table (PRD-faraid.md §30.2):
 * - quick: heir_type + count, person fields NULL;
 * - named (ADR-060): count=1 + person_name + alive_at_death_status +
 *   religion_status + lineage_status, impediment fields shared by both.
 */
#[Fillable([
    'case_id', 'heir_type', 'count', 'impediment_type', 'impediment_determination',
    'person_name', 'alive_at_death_status', 'religion_status', 'lineage_status',
])]
class FaraidCaseHeir extends Model
{
    use HasFactory;

    public function case(): BelongsTo
    {
        return $this->belongsTo(FaraidCase::class, 'case_id');
    }
}
