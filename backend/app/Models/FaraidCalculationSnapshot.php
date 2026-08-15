<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-049 #2/Consequence. Immutable audit trail — write-once
 * from FaraidController::calculate(), never updated. No organization_id of
 * its own, same reasoning as FaraidCaseHeir (reached only via FaraidCase).
 */
#[Fillable([
    'case_id', 'engine_version', 'rule_profile_version',
    'input_hash', 'input_json', 'result_json', 'created_by',
])]
class FaraidCalculationSnapshot extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'input_json' => 'array',
            'result_json' => 'array',
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(FaraidCase::class, 'case_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
