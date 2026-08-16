<?php

namespace App\Faraid\Domain;

/**
 * PRD-faraid.md §9 — lineage (nasab) status of a named heir. Only
 * CONFIRMED may automatically affect entitlement; DISPUTED/UNKNOWN are
 * high-impact unresolved facts → REVIEW_REQUIRED (ADR-060 #4). This is the
 * "disputed paternity/nasab" case PRD §4.3 says the calculator must not
 * adjudicate automatically.
 */
enum LineageStatus: string
{
    case CONFIRMED = 'CONFIRMED';
    case DISPUTED = 'DISPUTED';
    case UNKNOWN = 'UNKNOWN';
}
