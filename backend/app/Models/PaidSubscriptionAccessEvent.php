<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Billing access provenance; not exposed on ordinary organization responses. */
#[Fillable(['organization_id', 'action', 'as_of', 'paid_through', 'actor_id'])]
final class PaidSubscriptionAccessEvent extends Model
{
    public const EXPIRED = 'paid_expiry_suspended';

    public const RENEWED = 'paid_renewal_restored';

    public const MANUAL_SUSPENDED = 'manual_suspended';

    public const MANUAL_RESTORED = 'manual_restored';

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Paid access history is append-only.'));
        self::deleting(fn () => throw new LogicException('Paid access history is append-only.'));
    }
}
