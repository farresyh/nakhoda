<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-070 #8. No organization_id of its own — scoped through its
 * parent message/ticket, same reasoning LlmProviderBalance's docblock gives
 * for staying outside BelongsToOrganization (never queried directly cross-org,
 * always reached via a ticket the caller already has access to).
 */
#[Fillable(['support_ticket_message_id', 'object_key', 'filename', 'mime_type', 'size'])]
class SupportTicketAttachment extends Model
{
    use HasFactory;

    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportTicketMessage::class, 'support_ticket_message_id');
    }
}
