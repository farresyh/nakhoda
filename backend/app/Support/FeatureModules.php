<?php

namespace App\Support;

/**
 * docs/adr.md ADR-046 #1. Canonical list of org-specific feature-module keys
 * storable in `organizations.enabled_modules` — validated against here on
 * write (PlatformOrganizationController::assignModules()) so the JSON array
 * never drifts into free-form typo'd strings.
 */
class FeatureModules
{
    private const MODULES = [
        'jw_calculators' => 'JW Agency — Calculator Suite',
        // Majestic ACP also requires the calculator suite; enrollment is explicit.
        'majestic_acp' => 'Jadual Anggaran ACP — FWD Majestic (requires JW calculators)',
        // docs/adr.md ADR-049 #1.
        'faraid_calculator' => 'Faraid Calculator',
        // docs/adr.md ADR-050 #10 — requires faraid_calculator also enabled.
        'faraid_estate' => 'Faraid Calculator — Estate Workflow (1B)',
        // docs/adr.md ADR-061 #4 — Munasakhat + Takharuj (Release 2).
        // Requires BOTH faraid_calculator AND faraid_estate (nested route
        // group), plus this key — org needs all three.
        'faraid_settlement' => 'Faraid — Munasakhat & Takharuj (Release 2)',
    ];

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return self::MODULES;
    }

    /**
     * @return string[]
     */
    public static function keys(): array
    {
        return array_keys(self::MODULES);
    }
}
