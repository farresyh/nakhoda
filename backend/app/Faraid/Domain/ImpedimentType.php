<?php

namespace App\Faraid\Domain;

/**
 * PRD §13.1 supported conceptual impediments. SLAVERY_LEGACY is retained as
 * a domain value (PRD §3.1/§8.4 treat it as historical, not a practical
 * modern input) but nothing in this engine version special-cases it beyond
 * the same confirmed/disqualify path as the other three.
 */
enum ImpedimentType: string
{
    case MURDER = 'MURDER';
    case DIFFERENT_RELIGION = 'DIFFERENT_RELIGION';
    case APOSTASY = 'APOSTASY';
    case SLAVERY_LEGACY = 'SLAVERY_LEGACY';
}
