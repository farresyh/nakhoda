<?php

namespace Database\Seeders;

use App\Models\FaraidRuleSource;
use Illuminate\Database\Seeder;

/**
 * docs/adr.md ADR-049 Consequence, PRD-faraid.md §38 ("Source register —
 * initial"). Platform-level governance data, not a local-dev fixture like
 * DatabaseSeeder — run explicitly (`php artisan db:seed --class=FaraidRuleSourceSeeder`)
 * once per environment, including production, before Faraid is enabled for
 * any real org. Idempotent via updateOrCreate keyed on `title` (the SRC-*
 * id), so re-running after a PRD correction is safe.
 */
class FaraidRuleSourceSeeder extends Seeder
{
    public function run(): void
    {
        $reviewedAt = now();

        $sources = [
            [
                'title' => 'SRC-MYGOV-FARAID-CALCULATOR',
                'authority' => 'MyGovernment / JKPTG service listing',
                'domain' => 'product_positioning',
                'jurisdiction' => 'Malaysia',
                'source_tier' => 'approved',
                'notes' => 'Establishes that the government calculator is a simulation/estimated distribution tool and uses Main/Alternate/Second heir input grouping.',
            ],
            [
                'title' => 'SRC-MYGOV-PRE-ESTATE',
                'authority' => 'MyGovernment',
                'domain' => 'process',
                'jurisdiction' => 'Malaysia',
                'source_tier' => 'approved',
                'notes' => 'Pre-distribution workflow: identify assets, debts, harta sepencarian, valid will/hibah, eligible heirs, Syariah Court verification where needed.',
            ],
            [
                'title' => 'SRC-MAIS-KFARAID',
                'authority' => 'Majlis Agama Islam Selangor, E-FARAID / K-FARAID',
                'domain' => 'heir_taxonomy',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'primary',
                'notes' => "Heir taxonomy, fard, asabah, hijab, 'Aul, named special cases, calculation examples.",
            ],
            [
                'title' => 'SRC-MAIS-WARIS-FARDU',
                'authority' => 'MAIS E-FARAID',
                'domain' => 'fard_shares',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'approved',
                'notes' => 'Canonical fixed shares and fard-heir descriptions.',
            ],
            [
                'title' => 'SRC-MAIS-BAITULMAL',
                'authority' => 'MAIS E-FARAID',
                'domain' => 'baitulmal',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'approved_selangor_only',
                'notes' => 'Selangor Baitulmal as final recipient where no heir / applicable residue remains.',
            ],
            [
                'title' => 'SRC-MAIS-UMARIYYATAIN',
                'authority' => 'MAIS E-FARAID',
                'domain' => 'special_case_umariyyatain',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'approved',
                'notes' => 'Two Umariyyatain worked cases.',
            ],
            [
                'title' => 'SRC-MAIS-MUSYTARIKAH',
                'authority' => 'MAIS E-FARAID',
                'domain' => 'special_case_musytarikah',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'approved',
                'notes' => 'Musytarikah trigger and equal sharing of the 1/3 sibling pool.',
            ],
            [
                'title' => 'SRC-MAIS-TAKHARUJ',
                'authority' => 'MAIS E-FARAID',
                'domain' => 'takharuj',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'approved_concept',
                'notes' => 'Takharuj concept, forms and consent principle. Out of scope for Release 1A (ADR-049 #4) — registered for the Phase 2 estate/settlement module.',
            ],
            [
                'title' => 'SRC-MAIS-MUNASAKHAT',
                'authority' => 'MAIS E-FARAID',
                'domain' => 'munasakhat',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'approved_concept',
                'notes' => 'Chained death / inherited entitlement becoming later estate. Out of scope for Release 1A (ADR-049 #4).',
            ],
            [
                'title' => 'SRC-MUFTIWP-ASABAH',
                'authority' => 'Jabatan Mufti Wilayah Persekutuan',
                'domain' => 'asabah',
                'jurisdiction' => 'Wilayah Persekutuan',
                'source_tier' => 'corroborating',
                'notes' => 'Independent confirmation of fard/asabah and three asabah classifications / agnatic priority.',
            ],
            [
                'title' => 'SRC-MAIS-HALANGAN',
                'authority' => 'MAIS E-FARAID',
                'domain' => 'impediments',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'approved_concept',
                'notes' => 'Inheritance impediments: killing, different religion, apostasy, slavery. Factual determination stays external to the calculator (aggregate-count input has no impediment field, ADR-049 #9).',
            ],
            [
                'title' => 'SRC-JAKIM-WASIAT-WAJIBAH',
                'authority' => 'e-Muamalat / national Muzakarah record',
                'domain' => 'wasiat_wajibah',
                'jurisdiction' => 'Malaysia',
                'source_tier' => 'advisory',
                'notes' => 'National Muzakarah treatment of qualifying grandchildren and one-third cap. Advisory only — not sufficient by itself to auto-enable in every state.',
            ],
            [
                'title' => 'SRC-MUFTINS-WASIAT-WAJIBAH',
                'authority' => 'Jabatan Mufti Kerajaan Negeri Sembilan',
                'domain' => 'wasiat_wajibah',
                'jurisdiction' => 'Negeri Sembilan',
                'source_tier' => 'governance_evidence',
                'notes' => 'Demonstrates state-level implementation/status consideration; records the decision as not gazetted.',
            ],
            [
                'title' => 'SRC-UM-ZAYD-SPECIAL-CASES',
                'authority' => 'Jurnal Syariah / Universiti Malaya, Zahari Mahad Musa',
                'domain' => 'special_case_akdariyyah',
                'jurisdiction' => 'Malaysia',
                'source_tier' => 'tier_b',
                'notes' => 'Supplemental specialist discussion of Zayd bin Thabit approaches including named special faraid cases. Akdariyyah still requires qualified production sign-off (ADR-049 #3/#8) before RuleProfile::$akdariyyahEnabled flips true.',
            ],
            // docs/adr.md ADR-061 #26 — two Mufti Selangor entries added for
            // Release 2 Takharuj. Registered alongside the pre-existing
            // SRC-MAIS-TAKHARUJ (ADR-049).
            [
                'title' => 'SRC-MUFTSEL-TAKHARUJ',
                'authority' => 'Jabatan Mufti Negeri Selangor, e-MUASYKIL Soal Jawab #7096 (2025)',
                'domain' => 'takharuj_redistribution',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'primary',
                'notes' => 'Live worked case: redistribution of the released share follows the mutually-agreed form — applied as an equal split (not a mandated single formula). Corroborates MAIS e-Faraid Takharuj page (research: docs/research/takharuj-verification.md).',
            ],
            [
                'title' => 'SRC-MUFTSEL-TAUDIH19',
                'authority' => 'Jabatan Mufti Negeri Selangor, Taudih al-Hukmi #19 (2023)',
                'domain' => 'takharuj_compensation',
                'jurisdiction' => 'Selangor',
                'source_tier' => 'primary',
                'notes' => 'Takharuj compensation may come from the estate OR from other (external) assets; all heirs must know their exact faraid shares before any release. MAIS e-Faraid point 6 adds: estate-funded compensation requires ALL heirs consent.',
            ],
        ];

        foreach ($sources as $source) {
            FaraidRuleSource::updateOrCreate(
                ['title' => $source['title']],
                [...$source, 'reviewed_at' => $reviewedAt]
            );
        }

        $this->command?->info('Seeded '.count($sources).' Faraid rule sources (PRD-faraid.md §38).');
    }
}
