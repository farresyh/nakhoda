<?php

namespace App\Faraid\Profiles;

use App\Faraid\Domain\ResiduePolicy\SelangorBaitulmalResiduePolicy;
use App\Faraid\Domain\RuleProfile;

/**
 * ADR-049 #7 — the only rule profile built in Release 1A.
 */
final class SelangorMaisSyafiiV1
{
    public const KEY = 'MY_SELANGOR_MAIS_SYAFII_V1';

    public const VERSION = '1.0.0';

    public static function make(): RuleProfile
    {
        return new RuleProfile(
            key: self::KEY,
            version: self::VERSION,
            residuePolicy: new SelangorBaitulmalResiduePolicy,
            akdariyyahEnabled: false,
        );
    }
}
