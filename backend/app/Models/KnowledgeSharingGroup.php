<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * docs/adr.md ADR-030 — PM-manual label row only; no self-serve create/join
 * UI in MVP scope (ADR-030 #8). Membership lives on
 * organizations.knowledge_sharing_group_id, not a pivot table (many orgs to
 * one group, never the reverse).
 */
#[Fillable(['name'])]
class KnowledgeSharingGroup extends Model
{
    use HasFactory;

    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }
}
