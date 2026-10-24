<?php

namespace App\Support;

/** ADR-091: one bounded budget, with explicit room for persistence/termination. */
final class RecordingProcessingPolicy
{
    public const WORK_SECONDS = 1740;

    public const JOB_SECONDS = 1800;

    public const LEASE_SECONDS = 1860;

    public const RESERVATION_SECONDS = 1920;

    public const QUEUED_SECONDS = 3600;

    public const ANALYSIS_SECONDS = 360;

    public const MAX_DURATION_SECONDS = 5400;

    public const MAX_CHUNKS = 9;

    public const CLEANUP_RETRY_SECONDS = 300;
}
