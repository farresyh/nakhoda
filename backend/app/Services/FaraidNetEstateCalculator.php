<?php

namespace App\Services;

use App\Models\FaraidAsset;
use App\Models\FaraidCase;

/**
 * docs/adr.md ADR-050 #4, PRD-faraid.md §10.2/FT-023. Plain arithmetic
 * aggregation over a case's confirmed line items — deliberately NOT part of
 * the pure-PHP Faraid domain engine (App\Faraid\Domain), since this is
 * accounting, not faraid law. Feeds its result into FaraidEngine/
 * MoneyAllocator as the same net_estate_sen input 1A already accepts as a
 * single field.
 */
class FaraidNetEstateCalculator
{
    /**
     * @return array{net_estate_sen: ?int, is_final: bool}
     */
    public function calculate(FaraidCase $case): array
    {
        if (! $this->isFullyResolved($case)) {
            // ADR-050 #6 — unresolved means withheld entirely, not a
            // best-effort partial figure.
            return ['net_estate_sen' => null, 'is_final' => false];
        }

        $grossAssets = 0;
        foreach ($case->assets as $asset) {
            if ($asset->estate_status === 'INCLUDED') {
                $grossAssets += $this->assetContribution($asset);
            }
        }

        $obligations = 0;
        foreach ($case->obligations as $obligation) {
            if ($obligation->status === 'CONFIRMED') {
                $obligations += $obligation->amount_sen;
            }
        }

        $hartaSepencarian = $case->harta_sepencarian_claim_status === 'CONFIRMED'
            ? ($case->harta_sepencarian_confirmed_amount_sen ?? 0)
            : 0;

        $wasiat = $case->wasiat_validation_status === 'VALIDATED'
            ? ($case->wasiat_amount_sen ?? 0)
            : 0;

        $net = $grossAssets - $hartaSepencarian - $obligations - $wasiat;

        // An insolvent estate (debts exceeding assets) has nothing left to
        // distribute — never pass a negative amount downstream to
        // MoneyAllocator, which has no meaningful behaviour for one.
        return ['net_estate_sen' => max(0, $net), 'is_final' => true];
    }

    private function assetContribution(FaraidAsset $asset): int
    {
        if ($asset->ownership_numerator === null || $asset->ownership_denominator === null) {
            return $asset->estimated_value_sen;
        }

        return intdiv($asset->estimated_value_sen * $asset->ownership_numerator, $asset->ownership_denominator);
    }

    private function isFullyResolved(FaraidCase $case): bool
    {
        foreach ($case->assets as $asset) {
            if ($asset->estate_status === 'PENDING_REVIEW') {
                return false;
            }
        }

        foreach ($case->obligations as $obligation) {
            if (in_array($obligation->status, ['PENDING', 'DISPUTED'], true)) {
                return false;
            }
        }

        if (in_array($case->wasiat_validation_status, ['PENDING', 'DISPUTED'], true)) {
            return false;
        }

        return $case->harta_sepencarian_claim_status !== 'PENDING';
    }
}
