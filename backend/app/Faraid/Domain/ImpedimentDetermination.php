<?php

namespace App\Faraid\Domain;

/**
 * PRD §13.1/§9 — only CONFIRMED_BY_AUTHORITY may automatically disqualify
 * an heir. DISPUTED or UNKNOWN on a declared impediment routes the whole
 * calculation to REVIEW_REQUIRED instead of guessing (PRD §9 "Rule").
 */
enum ImpedimentDetermination: string
{
    case CONFIRMED_BY_AUTHORITY = 'CONFIRMED_BY_AUTHORITY';
    case DISPUTED = 'DISPUTED';
    case UNKNOWN = 'UNKNOWN';
}
