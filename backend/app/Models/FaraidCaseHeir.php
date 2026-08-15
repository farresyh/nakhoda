<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-049 #9. No organization_id of its own — reached only
 * through its owning FaraidCase (already org/owner-scoped), same shape as
 * RoleplayMessage under RoleplaySession.
 */
#[Fillable(['case_id', 'heir_type', 'count', 'impediment_type', 'impediment_determination'])]
class FaraidCaseHeir extends Model
{
    use HasFactory;

    public function case(): BelongsTo
    {
        return $this->belongsTo(FaraidCase::class, 'case_id');
    }
}
