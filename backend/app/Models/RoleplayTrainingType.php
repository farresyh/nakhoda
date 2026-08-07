<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * ROLE-2 (docs/prd.md §8.5), docs/adr.md ADR-026 #6 — org-scoped config,
 * not a free string on RoleplayScenario. Seeded with DEFAULTS on every
 * organization's creation, see seedDefaultsFor() and Organization::booted().
 */
#[Fillable(['organization_id', 'name', 'status', 'evaluation_method'])]
class RoleplayTrainingType extends Model
{
    use BelongsToOrganization, HasFactory;

    public const DEFAULTS = [
        'Objection Handling',
        'Product Explanation',
        'Cold Approach',
        'Follow-up',
        'Closing',
        'Difficult Customer',
    ];

    public static function seedDefaultsFor(Organization $organization): void
    {
        foreach (self::DEFAULTS as $name) {
            self::create([
                'organization_id' => $organization->id,
                'name' => $name,
                'status' => 'active',
            ]);
        }
    }
}
