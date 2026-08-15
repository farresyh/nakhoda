<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-050 #1. Funeral expenses live here too (type=FUNERAL),
 * not a separate table. No organization_id of its own — same reasoning as
 * FaraidAsset.
 */
#[Fillable(['case_id', 'type', 'amount_sen', 'status', 'reference'])]
class FaraidObligation extends Model
{
    use HasFactory;

    public function case(): BelongsTo
    {
        return $this->belongsTo(FaraidCase::class, 'case_id');
    }
}
