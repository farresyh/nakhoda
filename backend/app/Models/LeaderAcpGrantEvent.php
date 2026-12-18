<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Append-only individual decisions. Group membership alone is never a grant. */
#[Fillable(['user_id', 'organization_id', 'sharing_group_id', 'granted', 'recorded_by', 'created_at'])]
class LeaderAcpGrantEvent extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['granted' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    public function grantsAccessIn(Organization $organization): bool
    {
        return $this->granted
            && $this->organization_id === $organization->id
            && $this->sharing_group_id !== null
            && $this->sharing_group_id === $organization->knowledge_sharing_group_id;
    }
}
