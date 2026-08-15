<?php

namespace App\Faraid\Domain;

/**
 * Release 1A special-case tags (ADR-049 #4/#8). Akdariyyah is included even
 * though it stays behind a disabled flag in production — the tag/engine
 * logic is built now, just never surfaced outside REVIEW_REQUIRED.
 */
enum SpecialCase: string
{
    case AUL = 'AUL';
    case UMARIYYATAIN = 'UMARIYYATAIN';
    case MUSYTARIKAH = 'MUSYTARIKAH';
    case MUADAH = 'MUADAH';
    case AKDARIYYAH = 'AKDARIYYAH';
}
