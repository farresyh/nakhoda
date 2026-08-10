<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-044 #4. Deliberately does NOT use BelongsToOrganization —
 * that trait auto-fills organization_id from auth()->user()->organization_id,
 * which is null for the only role that ever writes this table
 * (platform_admin). organization_id is always set explicitly by the
 * controller from the route-bound Organization instead. Reachable only via
 * /api/platform/* (EnsurePlatformAdmin), so no tenant-isolation gap.
 */
#[Fillable(['organization_id', 'period_start', 'period_end', 'amount', 'receipt_path', 'tier_at_payment', 'recorded_by'])]
class SubscriptionPayment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    // Named recordedByUser(), not recordedBy() — Eloquent's array/JSON
    // serializer snake_cases a relation's method name, which would
    // otherwise collide with (and silently overwrite) the raw recorded_by
    // FK column in API responses. Same reasoning as RoleplayScenario's
    // creator() vs createdBy() — confirmed live during this build's own
    // browser testing (the frontend's "Recorded By" column read undefined
    // until this rename), not just reasoned about in the abstract.
    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
