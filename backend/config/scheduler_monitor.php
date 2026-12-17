<?php

return [
    // A dedicated 32-byte random value encoded in lowercase hexadecimal. No token = no instrumentation.
    'token' => env('SCHEDULER_MONITOR_TOKEN', ''),
    // Local storage, shared by releases, the app and its single scheduler on the same host.
    'directory' => storage_path('framework/scheduler-heartbeat'),
];
