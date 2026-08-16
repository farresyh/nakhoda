<?php

namespace App\Faraid\Domain;

/**
 * PRD-faraid.md §9 — religion status of a named heir. MUSLIM contributes
 * normally; NON_MUSLIM is a confirmed disqualifying fact (PRD §13.2 — a
 * non-Muslim does not inherit a Muslim deceased's faraid estate), handled
 * via the same DIFFERENT_RELIGION impediment pathway (ADR-060 #8).
 * DISPUTED/UNKNOWN are high-impact unresolved facts → REVIEW_REQUIRED
 * (ADR-060 #4).
 */
enum ReligionStatus: string
{
    case MUSLIM = 'MUSLIM';
    case NON_MUSLIM = 'NON_MUSLIM';
    case DISPUTED = 'DISPUTED';
    case UNKNOWN = 'UNKNOWN';
}
