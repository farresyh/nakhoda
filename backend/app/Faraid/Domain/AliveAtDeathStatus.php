<?php

namespace App\Faraid\Domain;

/**
 * PRD-faraid.md §9 — was this person alive at the deceased's death?
 * Only YES contributes to the heir count. NO is an input error (PRD §32.1:
 * "person marked dead before deceased cannot be counted as direct heir"),
 * UNKNOWN is a high-impact unresolved fact → REVIEW_REQUIRED (ADR-060 #9/#4).
 */
enum AliveAtDeathStatus: string
{
    case YES = 'YES';
    case NO = 'NO';
    case UNKNOWN = 'UNKNOWN';
}
