<?php

namespace App\Faraid\Http;

use App\Faraid\Domain\CalculationInput;
use App\Faraid\Domain\CalculationResult;
use App\Faraid\Domain\FaraidEngine;
use App\Faraid\Domain\HeirResult;
use App\Faraid\Domain\MoneyAllocator;
use App\Faraid\Domain\NamedHeirInput;
use App\Faraid\Domain\Rational;
use App\Faraid\Domain\RuleProfile;
use Illuminate\Support\Collection;

/**
 * Pure JSON serialization & conserved-amount hydration for Faraid endpoints.
 * Extracted from FaraidController to separate HTTP orchestration from payload
 * shaping without changing any response contract.
 */
final class FaraidCaseSerializer
{
    /**
     * @return array<string, mixed>
     */
    public function serializeProfile(RuleProfile $profile): array
    {
        return [
            'key' => $profile->key,
            'version' => $profile->version,
            'akdariyyah_enabled' => $profile->akdariyyahEnabled,
            'engine_version' => FaraidEngine::VERSION,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeInput(CalculationInput $input): array
    {
        $impedimentDeclarations = [];
        foreach ($input->heirs as $heir) {
            if ($heir->impedimentType !== null) {
                $impedimentDeclarations[] = [
                    'heir_type' => $heir->type->value,
                    'count' => $heir->count,
                    'impediment_type' => $heir->impedimentType->value,
                    'impediment_determination' => $heir->impedimentDetermination->value,
                ];
            }
        }

        // docs/adr.md ADR-060 — named mode snapshots carry the raw person list separately.
        $namedHeirs = array_map(fn (NamedHeirInput $named) => [
            'heir_type' => $named->type->value,
            'name' => $named->name,
            'alive_at_death_status' => $named->aliveAtDeath->value,
            'religion_status' => $named->religionStatus->value,
            'lineage_status' => $named->lineageStatus->value,
            'impediment_type' => $named->impedimentType?->value,
            'impediment_determination' => $named->impedimentDetermination?->value,
        ], $input->namedHeirs);

        return [
            'deceased_gender' => $input->deceasedGender->value,
            'mode' => $input->namedHeirs !== [] ? 'named' : 'quick',
            'heirs' => $input->heirCounts,
            'heirs_with_impediment' => $impedimentDeclarations,
            'named_heirs' => $namedHeirs,
            'net_estate_sen' => $input->netEstateSen,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeResult(CalculationResult $result): array
    {
        $netEstateSen = $result->netEstateSen;

        return [
            'status' => $result->status->value,
            'profile' => $result->profile,
            'profile_version' => $result->profileVersion,
            'heirs' => array_map(fn ($heir) => $this->serializeHeir($heir, $netEstateSen), $result->heirs),
            'blocked_heirs' => array_map(fn ($heir) => $this->serializeHeir($heir, $netEstateSen), $result->blockedHeirs),
            'case_flags' => $result->caseFlags,
            'assumptions' => $result->assumptions,
            'warnings' => $result->warnings,
            'residue_recipient' => $result->residueRecipient,
            'residue_share' => $result->residueShare !== null ? $this->serializeRational($result->residueShare) : null,
            'residue_amount_sen' => $result->residueAmountSen ?? $this->deriveAmountSen($result->residueShare, $netEstateSen),
            'net_estate_sen' => $netEstateSen,
            'trace' => array_map(fn ($entry) => [
                'sequence' => $entry->sequence,
                'stage' => $entry->stage,
                'message_key' => $entry->messageKey,
                'rule_id' => $entry->ruleId,
                'data' => $entry->data,
                'source_ids' => $entry->sourceIds,
            ], $result->trace),
            'source_ids' => $result->sourceIds,
        ];
    }

    /**
     * docs/adr.md ADR-050 #3 — overrides floor-approx amounts with exact
     * conserved sen allocation across heirs + residue.
     *
     * @param  array<string, mixed>  $serialized
     * @return array<string, mixed>
     */
    public function applyConservedAmounts(array $serialized, CalculationResult $result, int $netEstateSen): array
    {
        $shares = [];
        foreach ($result->heirs as $i => $heir) {
            $shares[$i] = $heir->finalShare ?? Rational::zero();
        }
        if ($result->residueShare !== null) {
            $shares['residue'] = $result->residueShare;
        }

        if ($shares === []) {
            $serialized['net_estate_sen'] = $netEstateSen;

            return $serialized;
        }

        $amounts = MoneyAllocator::allocate($shares, $netEstateSen);

        foreach ($serialized['heirs'] as $i => &$heirRow) {
            $heirRow['amount_sen'] = $amounts[$i] ?? 0;
        }
        unset($heirRow);

        if (array_key_exists('residue', $amounts)) {
            $serialized['residue_amount_sen'] = $amounts['residue'];
        }

        $serialized['net_estate_sen'] = $netEstateSen;

        return $serialized;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function assetsToArray(Collection $assets): array
    {
        return $assets->map(fn ($asset) => [
            'type' => $asset->type,
            'description' => $asset->description,
            'estimated_value_sen' => $asset->estimated_value_sen,
            'estate_status' => $asset->estate_status,
            'ownership_numerator' => $asset->ownership_numerator,
            'ownership_denominator' => $asset->ownership_denominator,
            'source_reference' => $asset->source_reference,
        ])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function obligationsToArray(Collection $obligations): array
    {
        return $obligations->map(fn ($obligation) => [
            'type' => $obligation->type,
            'amount_sen' => $obligation->amount_sen,
            'status' => $obligation->status,
            'reference' => $obligation->reference,
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeHeir(HeirResult $heir, ?int $netEstateSen): array
    {
        return [
            'heir_type' => $heir->heirType->value,
            'name' => $heir->name,
            'status' => $heir->status->value,
            'method' => $heir->method?->value,
            'original_share' => $heir->originalShare !== null ? $this->serializeRational($heir->originalShare) : null,
            'final_share' => $heir->finalShare !== null ? $this->serializeRational($heir->finalShare) : null,
            'blocked_by' => $heir->blockedBy?->value,
            'rule_ids' => $heir->ruleIds,
            'explanation_keys' => $heir->explanationKeys,
            'amount_sen' => $heir->amountSen ?? $this->deriveAmountSen($heir->finalShare, $netEstateSen),
        ];
    }

    private function deriveAmountSen(?Rational $share, ?int $netEstateSen): ?int
    {
        if ($share === null || $netEstateSen === null || $share->isZero()) {
            return null;
        }

        return intdiv($share->numerator * $netEstateSen, $share->denominator);
    }

    /**
     * @return array{numerator: int, denominator: int, display: string, percentage: float}
     */
    private function serializeRational(Rational $rational): array
    {
        return [
            'numerator' => $rational->numerator,
            'denominator' => $rational->denominator,
            'display' => $rational->toDisplayString(),
            'percentage' => round(($rational->numerator / $rational->denominator) * 100, 4),
        ];
    }
}
