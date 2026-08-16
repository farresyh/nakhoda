<?php

namespace App\Faraid\Domain\Settlement;

/**
 * docs/adr.md ADR-061 #18 — where the compensation (iwadh/pampasan) to the
 * withdrawing heir comes from. Research (docs/research/takharuj-verification.md)
 * corrected the original design here: BOTH forms are sanctioned by MAIS and
 * JMNS Taudih al-Hukmi #19 — external (from the remaining heirs' own wealth,
 * the canonical "buy-out") OR from the estate itself (in which case the
 * estate legitimately shrinks and ALL heirs must consent — MAIS point 6,
 * enforced as a validation gate in the settlement controller).
 *
 * Each form has a different money-conservation invariant:
 * - EXTERNAL: the estate ledger is conserved — sum(final) == net_estate_sen
 *   (compensation flows in from outside the estate).
 * - ESTATE: the estate shrinks — sum(final) == net_estate_sen - compensation.
 */
enum CompensationSource: string
{
    case EXTERNAL = 'EXTERNAL';
    case ESTATE = 'ESTATE';

    public function label(): string
    {
        return match ($this) {
            self::EXTERNAL => 'Daripada harta waris lain (luar harta pusaka)',
            self::ESTATE => 'Daripada harta pusaka itu sendiri',
        };
    }

    public function explanation(): string
    {
        return match ($this) {
            self::EXTERNAL => 'Pampasan dibayar daripada harta peribadi waris-waris lain; jumlah harta pusaka tidak berkurang.',
            self::ESTATE => 'Pampasan diambil daripada harta pusaka; jumlah harta pusaka berkurang dan SEMUA waris wajib bersetuju (MAIS point 6).',
        };
    }

    /**
     * @return string[]
     */
    public function sourceIds(): array
    {
        return match ($this) {
            // MAIS e-Faraid Takharuj page + JMNS Taudih al-Hukmi #19 both
            // sanction compensation from the heirs' own property OR from the
            // estate (ADR-061 #26).
            self::EXTERNAL, self::ESTATE => ['SRC-MAIS-TAKHARUJ', 'SRC-MUFTSEL-TAUDIH19'],
        };
    }
}
