<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Notification infra minimum (docs/adr.md ADR-016, ADR-024 #7) — created
 * only via NotificationService, never directly. `type` stays a plain string
 * (not an enum) since Phase 8 is expected to add more event types onto this
 * same table.
 *
 * Named `App\Models\Notification` deliberately, distinct from Laravel's
 * built-in `Illuminate\Notifications\DatabaseNotification` — User already
 * has the framework's `Notifiable` trait (unused so far in this app), so
 * this model's User relation is exposed as `appNotifications()`, not
 * `notifications()`, to avoid silently overriding the trait's own method.
 */
#[Fillable(['organization_id', 'user_id', 'type', 'title', 'body', 'link', 'unanswered_question_id', 'read_at'])]
class Notification extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function unansweredQuestion(): BelongsTo
    {
        return $this->belongsTo(UnansweredQuestion::class);
    }
}
