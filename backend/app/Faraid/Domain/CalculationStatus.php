<?php

namespace App\Faraid\Domain;

/**
 * PRD §35 — distinct outcomes; uncertainty is never silently coerced into a
 * guessed CALCULATED result.
 */
enum CalculationStatus: string
{
    case INPUT_ERROR = 'INPUT_ERROR';
    case CALCULATED = 'CALCULATED';
    case REVIEW_REQUIRED = 'REVIEW_REQUIRED';
    case UNSUPPORTED_CASE = 'UNSUPPORTED_CASE';
}
