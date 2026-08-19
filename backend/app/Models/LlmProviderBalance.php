<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-069 #7. Platform-level, not org-scoped — same reasoning
 * as SubscriptionPayment for skipping BelongsToOrganization (there is no
 * organization_id here at all, this tracks OUR platform accounts, not any
 * tenant's data). Written only via /api/platform/* (EnsurePlatformAdmin).
 */
#[Fillable(['provider', 'amount', 'note', 'recorded_by'])]
class LlmProviderBalance extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
        ];
    }

    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
