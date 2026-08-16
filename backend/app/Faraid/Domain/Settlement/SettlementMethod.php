<?php

namespace App\Faraid\Domain\Settlement;

/**
 * docs/adr.md ADR-061 #17 — how the released share of a withdrawing heir
 * (Takharuj) is redistributed to the remaining heirs. NOT a single mandated
 * formula — research against MAIS e-Faraid + Jabatan Mufti Selangor (see
 * docs/research/takharuj-verification.md) confirms the split is by agreement,
 * and this is the closed set of sanctioned deterministic methods. Each
 * method carries the official sources that sanction it (exposed via the
 * settlement API for the UI's "source" links).
 */
enum SettlementMethod: string
{
    // MAIS e-Faraid: "Bahagian waris yang menarik diri akan dibahagi sama rata
    // ..."; JMNS e-Muasykil #7096 applied an equal split in a live 2025 case.
    case EQUAL_SPLIT = 'EQUAL_SPLIT';

    // MAIS e-Faraid: "...atau mengikut hukum faraid"; eFaraid.com's default
    // for the estate-funded form ("mengikut nisbah faraid mereka").
    case PER_FARAID_RATIO = 'PER_FARAID_RATIO';

    // MAIS e-Faraid: "...atau mengikut kadar sumbangan yang diberikan oleh
    // setiap waris"; eFaraid.com for the externally-paid form.
    case PER_CONTRIBUTION = 'PER_CONTRIBUTION';

    // MAIS e-Faraid: recipients "boleh terdiri daripada seorang, lebih
    // daripada seorang atau kesemua waris yang tinggal" — designate one/some.
    case DESIGNATED_RECIPIENT = 'DESIGNATED_RECIPIENT';

    // MAIS e-Faraid Form 2: "seolah-olah waris yang menarik diri tidak wujud"
    // — proportional renormalization. Default method for the estate-funded
    // form per the research.
    case PROPORTIONAL_RENORMALIZE = 'PROPORTIONAL_RENORMALIZE';

    /**
     * Bahasa Melayu label for the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::EQUAL_SPLIT => 'Sama rata',
            self::PER_FARAID_RATIO => 'Ikut nisbah faraid',
            self::PER_CONTRIBUTION => 'Ikut kadar sumbangan',
            self::DESIGNATED_RECIPIENT => 'Penerima designate',
            self::PROPORTIONAL_RENORMALIZE => 'Seolah-olah tidak wujud (renormalize)',
        };
    }

    /**
     * Bahasa Melayu short explanation for the UI (settlement wizard's method
     * picker), grounded in the research findings.
     */
    public function explanation(): string
    {
        return match ($this) {
            self::EQUAL_SPLIT => 'Bahagian yang dilepaskan dibahagi sama rata kepada semua waris yang tinggal.',
            self::PER_FARAID_RATIO => 'Bahagian yang dilepaskan dibahagi mengikut nisbah bahagian faraid setiap waris yang tinggal.',
            self::PER_CONTRIBUTION => 'Bahagian yang dilepaskan dibahagi mengikut kadar sumbangan yang diberikan oleh setiap waris.',
            self::DESIGNATED_RECIPIENT => 'Bahagian yang dilepaskan diberikan kepada waris penerima yang ditetapkan (seorang atau lebih).',
            self::PROPORTIONAL_RENORMALIZE => 'Bahagian yang dilepaskan diagihkan seolah-olah waris yang menarik diri tidak wujud (renormalisasi nisbah faraid).',
        };
    }

    /**
     * docs/adr.md ADR-061 #26 — source register entries sanctioning this
     * method. SRC-MAIS-TAKHARUJ exists since ADR-049; the two Mufti Selangor
     * entries are added by this slice.
     *
     * @return string[]
     */
    public function sourceIds(): array
    {
        return match ($this) {
            self::EQUAL_SPLIT => ['SRC-MAIS-TAKHARUJ', 'SRC-MUFTSEL-TAKHARUJ'],
            self::PER_FARAID_RATIO => ['SRC-MAIS-TAKHARUJ'],
            self::PER_CONTRIBUTION => ['SRC-MAIS-TAKHARUJ'],
            self::DESIGNATED_RECIPIENT => ['SRC-MAIS-TAKHARUJ', 'SRC-MUFTSEL-TAKHARUJ'],
            self::PROPORTIONAL_RENORMALIZE => ['SRC-MAIS-TAKHARUJ', 'SRC-MUFTSEL-TAKHARUJ'],
        };
    }
}
