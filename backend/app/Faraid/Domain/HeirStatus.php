<?php

namespace App\Faraid\Domain;

enum HeirStatus: string
{
    case ELIGIBLE = 'ELIGIBLE';
    case BLOCKED = 'BLOCKED';
    case DISQUALIFIED = 'DISQUALIFIED';
    case REVIEW_REQUIRED = 'REVIEW_REQUIRED';
}
