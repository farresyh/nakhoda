<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * docs/adr.md ADR-070. `created_by` is the sole ownership boundary for
 * edit/delete (#5/#6) — leader's org-wide visibility (#1) does not extend to
 * mutating a ticket it didn't create. `status` is founder-controlled only
 * (#2); OPEN_STATUSES/SOLVED_STATUSES power the All/Open/Solved tab split
 * (#11), same convention as UnansweredQuestion::PENDING_STATUSES/RESOLVED_STATUSES.
 */
#[Fillable(['organization_id', 'created_by', 'subject', 'category', 'priority', 'status'])]
class SupportTicket extends Model
{
    use BelongsToOrganization, HasFactory;

    public const OPEN_STATUSES = ['open', 'in_progress', 'on_hold'];

    public const SOLVED_STATUSES = ['solved'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class);
    }
}
