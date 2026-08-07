<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\VisibleAcrossSharingGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['organization_id', 'name', 'description', 'sort_order', 'status'])]
class KnowledgeCategory extends Model
{
    use BelongsToOrganization, HasFactory, VisibleAcrossSharingGroup;

    // docs/adr.md ADR-030 — same reasoning as Product::sharedVisibilityStatuses().
    protected static function sharedVisibilityStatuses(): array
    {
        return ['active'];
    }
}
