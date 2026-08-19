<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * docs/adr.md ADR-070 #4. `organization_id` is always the TICKET's
 * organization, set explicitly by the controller — never trusted to
 * BelongsToOrganization's auto-fill-from-auth-user, since a platform_admin
 * author has organization_id=null and would otherwise violate the NOT NULL
 * column. Immutable once created (no update route) — no editing/deleting a
 * posted message, only new replies.
 */
#[Fillable(['support_ticket_id', 'organization_id', 'author_id', 'body'])]
class SupportTicketMessage extends Model
{
    use BelongsToOrganization, HasFactory;

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupportTicketAttachment::class);
    }
}
