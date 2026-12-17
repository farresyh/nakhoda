<?php

return [
    // Rollout gate for NEW organizations/ledger operations only. Already
    // scheduled payments remain serviced when enrollment is paused again.
    'service_period_enrollment' => env('BILLING_SERVICE_PERIOD_ENROLLMENT', false),

    // Separate from the preview and existing unpaid-trial scheduler.
    'paid_subscription_expiry_enabled' => env('PAID_SUBSCRIPTION_EXPIRY_ENABLED', false),
];
