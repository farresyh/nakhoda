<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-061 #14. Takharuj (and future settlement types) storage —
 * the consensual post-entitlement workflow. Owns its own organization_id via
 * BelongsToOrganization (root AGENTS.md's mandatory correction, same as
 * ADR-049 #11): tenant isolation is enforced by the global scope, and the
 * controller additionally enforces the case owner bar (ADR-061 #15).
 *
 * The decision JSON columns are cast to arrays so the controller can read/
 * write the settlement's recorded method, participants, withdrawals,
 * compensation and consent records directly.
 */
#[Fillable([
    'organization_id', 'case_id', 'snapshot_id', 'settlement_number', 'type', 'status',
    'method', 'compensation_source', 'participants', 'withdrawals', 'compensation',
    'consent_records', 'result', 'created_by',
])]
class FaraidSettlement extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return [
            'method' => 'array',
            'compensation_source' => 'array',
            'participants' => 'array',
            'withdrawals' => 'array',
            'compensation' => 'array',
            'consent_records' => 'array',
            'result' => 'array',
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(FaraidCase::class, 'case_id');
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(FaraidCalculationSnapshot::class, 'snapshot_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
