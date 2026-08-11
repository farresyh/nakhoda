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
