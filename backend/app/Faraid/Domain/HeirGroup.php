<?php

namespace App\Faraid\Domain;

/**
 * PRD §8 — MAIS K-Faraid's practical Main/Alternate/Secondary heir grouping.
 */
enum HeirGroup: string
{
    case MAIN = 'WARIS_UTAMA';
    case ALTERNATE = 'WARIS_GANTI';
    case SECONDARY = 'WARIS_KEDUA';
}
