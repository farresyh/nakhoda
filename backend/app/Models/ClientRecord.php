<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-077 — Client Tracker. `created_by` is the owner (an agent
 * or a leader); visibility is split inside ClientRecordController (agent =
 * own only, leader = whole org but agent-owned rows are view-only), not by a
 * global scope. All fields except client_name/date are optional data — none
 * of the enum columns is a lifecycle status (no active/inactive concept).
 *
 * Named creator(), not createdBy() — Eloquent's array/JSON serializer
 * snake_cases a relation's method name, which would otherwise collide with
 * (and silently overwrite) the raw created_by FK column in API responses
 * (same pattern RoleplayScenario::creator(), ADR-077 #3). Ownership checks
 * must read the plain created_by integer; this relation is only for
 * displaying the owner's name (the leader-only Owner column).
 */
#[Fillable([
    'organization_id', 'created_by', 'client_name', 'date', 'ic_number',
    'certificate_number', 'phone_number', 'payment_status', 'monthly_sen',
    'payment_collected', 'payment_method', 'due_date', 'issue_date',
    'policy_status', 'wasiat', 'birthday', 'area', 'school_name', 'retired',
])]
class ClientRecord extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return [
            // date:Y-m-d (not plain `date`) so the API serializes these as
            // clean YYYY-MM-DD strings — the frontend feeds them straight
            // into native <input type="date"> / DatePicker values (ADR-077 #4).
            'date' => 'date:Y-m-d',
            'monthly_sen' => 'integer',
            'payment_collected' => 'integer',
            'due_date' => 'date:Y-m-d',
            'issue_date' => 'date:Y-m-d',
            'wasiat' => 'boolean',
            'birthday' => 'date:Y-m-d',
            'retired' => 'boolean',
        ];
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->isAgent()) {
            $query->where('client_records.created_by', $user->id);
        }
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
