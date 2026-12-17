<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Mutable worker projection; period boundaries and the receipt remain on the ledger. */
#[Fillable(['state', 'last_applied_at', 'due_on'])]
final class SubscriptionPaymentEffect extends Model
{
    protected $primaryKey = 'payment_id';

    public $incrementing = false;

    protected $visible = ['state'];

    public const SCHEDULED = 'scheduled';

    public const APPLIED = 'applied';

    public const HISTORY = 'history';

    public const REVIEW = 'review';
}
