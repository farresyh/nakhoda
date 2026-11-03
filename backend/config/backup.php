<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backup staging
    |--------------------------------------------------------------------------
    |
    | Dumps are written here before they are verified and uploaded. Each attempt
    | gets its own directory so two entry points running at the same second can
    | never write the same file, and a kill leaves an identifiable leftover.
    |
    */

    'staging' => storage_path('app/backups/staging'),

    /*
    |--------------------------------------------------------------------------
    | Process lock
    |--------------------------------------------------------------------------
    |
    | One process-lifetime mutex for every backup entry point (weekly, operator,
    | deployment gate). It must live on the shared release storage, or a
    | deployment runs against a lock nobody else can see.
    |
    */

    'lock_path' => storage_path('app/backups/backup.lock'),

    /*
    |--------------------------------------------------------------------------
    | Deployment gate
    |--------------------------------------------------------------------------
    |
    | The whole checkpoint must finish well inside Forge's ten-minute deployment
    | limit. This budget is propagated to every stage, so a slow database stops
    | the release instead of overrunning the deployment window.
    |
    */

    'gate_deadline_seconds' => (int) env('BACKUP_GATE_DEADLINE_SECONDS', 180),

    /*
    | How many complete pre-migration checkpoints are kept before the cleanup
    | command ages the oldest out. Checkpoints are never pruned by the run that
    | creates them.
    */

    'checkpoint_retention' => 8,

];
