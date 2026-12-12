<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only record of a manual correction or void. */
#[Fillable(['payment_revision', 'actor_id', 'action', 'reason', 'before', 'after'])]
class SubscriptionPaymentAuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Subscription payment audit events may not be changed.'));
        static::deleting(fn () => throw new LogicException('Subscription payment audit events may not be deleted.'));
    }

    protected function casts(): array
    {
        return [
            'payment_revision' => 'integer',
            'before' => 'array',
            'after' => 'array',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
