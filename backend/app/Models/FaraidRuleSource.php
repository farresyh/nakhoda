<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * docs/adr.md ADR-049 Consequence, PRD-faraid.md §30.6. Platform-level
 * governance register, not tenant data — no BelongsToOrganization (same
 * reasoning as the migration's own docblock).
 */
#[Fillable(['authority', 'title', 'domain', 'jurisdiction', 'source_tier', 'reviewed_at', 'notes'])]
class FaraidRuleSource extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }
}
