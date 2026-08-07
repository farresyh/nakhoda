<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\VisibleAcrossSharingGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['organization_id', 'name', 'provider_reference', 'product_code', 'description', 'effective_date', 'status'])]
class Product extends Model
{
    use BelongsToOrganization, HasFactory, VisibleAcrossSharingGroup;

    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
        ];
    }

    // docs/adr.md ADR-030 — products have no draft/publish concept of their
    // own; "active" is the closest analogue to "meant to be seen by others".
    protected static function sharedVisibilityStatuses(): array
    {
        return ['active'];
    }
}
