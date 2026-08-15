<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-050 #1. No organization_id of its own — reached only via
 * its owning FaraidCase (already org/owner-scoped), same shape as
 * FaraidCaseHeir. Read-write only while the owning case has no snapshot yet
 * (ADR-050 #8's freeze rule) — enforced in the controller, not here.
 */
#[Fillable([
    'case_id', 'type', 'description', 'estimated_value_sen', 'estate_status',
    'ownership_numerator', 'ownership_denominator', 'source_reference',
])]
class FaraidAsset extends Model
{
    use HasFactory;

    public function case(): BelongsTo
    {
        return $this->belongsTo(FaraidCase::class, 'case_id');
    }
}
