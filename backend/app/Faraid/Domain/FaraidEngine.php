<?php

namespace App\Faraid\Domain;

use App\Faraid\Domain\Rules\AsabahResolver;
use App\Faraid\Domain\Rules\FardResolver;
use App\Faraid\Domain\Rules\FardShare;
use App\Faraid\Domain\Rules\HijabResolver;

/**
 * Gate 4 scope: Gate 2/3's Main + secondary heirs, plus four named special
 * cases — Akdariyyah (behind a disabled-by-default flag, PRD §18),
 * grandfather-with-siblings muqasamah (PRD §15, including Mu'adah),
 * Musytarikah (PRD §17), and Umariyyatain (PRD §16). Each is scoped to
 * exactly the pattern this session has a verified formula/golden number
 * for — anything shaped similarly but outside that verified scope still
 * fails safely to REVIEW_REQUIRED/UNSUPPORTED_CASE rather than guessing:
 *
 * - Grandfather+siblings is only computed for real when NO other fard heir
 *   is present and NO sister is involved (PRD §15.2's "without other fard
 *   heirs" branch, matching FT-009/010/011 exactly). §15.3's three-way
 *   comparison (with other fard heirs) and any sister-involving grandfather
 *   combination outside the exact Akdariyyah shape stay REVIEW_REQUIRED —
 *   this session has no verified numbers for either.
 * - A full+paternal sibling tier coexisting WITHOUT a grandfather present
 *   remains this engine's own scope cut (UNSUPPORTED_CASE, unchanged from
 *   Gate 3) — WITH a grandfather, PRD §15.5/§15.6 (Mu'adah) explicitly
 *   covers that exact coexistence, so it's handled for real instead.
 */
final class FaraidEngine
{
    /**
     * Stamped onto every persisted faraid_calculation_snapshots row
     * (FaraidController::calculate()) — bump whenever a resolver's logic
     * changes, so a past snapshot stays traceable to the engine behaviour
     * that actually produced it, independent of the rule profile's own
     * version (RuleProfile::$version).
     */
    public const VERSION = '1.1.0';

    /** @var HeirType[] */
    private const SUPPORTED_TYPES = [
        HeirType::HUSBAND, HeirType::WIFE, HeirType::FATHER, HeirType::MOTHER,
        HeirType::SON, HeirType::DAUGHTER,
        HeirType::PATERNAL_GRANDFATHER, HeirType::PATERNAL_GRANDMOTHER, HeirType::MATERNAL_GRANDMOTHER,
        HeirType::FULL_BROTHER, HeirType::PATERNAL_BROTHER, HeirType::MATERNAL_BROTHER,
        HeirType::FULL_SISTER, HeirType::PATERNAL_SISTER, HeirType::MATERNAL_SISTER,
        // ADR-055 slice 1 — "supported" here only means past the type gate;
        // hasSonsChildScopeConflict() below still fails safe to
        // UNSUPPORTED_CASE for the combinations this slice didn't verify.
        HeirType::SONS_SON, HeirType::SONS_DAUGHTER,
    ];

    public static function calculate(CalculationInput $input, RuleProfile $profile): CalculationResult
    {
        $inputViolations = $input->validate();
        if ($inputViolations !== []) {
            return new CalculationResult(
                status: CalculationStatus::INPUT_ERROR,
                profile: $profile->key,
                profileVersion: $profile->version,
                warnings: $inputViolations,
            );
        }

        $unresolvedFactWarning = self::firstUnresolvedFact($input);
        if ($unresolvedFactWarning !== null) {
            return new CalculationResult(
                status: CalculationStatus::REVIEW_REQUIRED,
                profile: $profile->key,
                profileVersion: $profile->version,
                warnings: [$unresolvedFactWarning],
            );
        }

        $disqualifiedHeirs = self::resolveConfirmedImpediments($input);

        $unsupported = self::unsupportedHeirTypes($input);
        if ($unsupported !== []) {
            return new CalculationResult(
                status: CalculationStatus::UNSUPPORTED_CASE,
                profile: $profile->key,
                profileVersion: $profile->version,
                warnings: array_map(
                    fn (HeirType $type) => "{$type->value} is not yet supported by this engine version (Gate 5+).",
                    $unsupported,
                ),
                blockedHeirs: $disqualifiedHeirs,
            );
        }

        $result = self::calculateNormalized($input, $profile);

        // docs/adr.md ADR-060 #11 — named mode results are per-individual
        // (each NamedHeirInput produces its own HeirResult carrying the
        // person's name), expanded here from the engine's grouped-by-type
        // output so every call site (result view, family tree, trace,
        // money allocation) sees the same per-person shape. Quick mode is
        // untouched (namedHeirs empty → pass-through).
        $result = self::expandNamedPersons($input, $result);

        $blockedHeirs = [...$result->blockedHeirs, ...$disqualifiedHeirs];
        $trace = $result->status === CalculationStatus::CALCULATED
            ? self::buildTrace($input, $result->heirs, $blockedHeirs, $result->residueRecipient, $result->residueShare)
            : $result->trace;

        if ($disqualifiedHeirs === [] && $trace === $result->trace) {
            return $result;
        }

        return new CalculationResult(
            status: $result->status,
            profile: $result->profile,
            profileVersion: $result->profileVersion,
            heirs: $result->heirs,
            blockedHeirs: $blockedHeirs,
            caseFlags: $result->caseFlags,
            assumptions: $result->assumptions,
            warnings: $result->warnings,
            residueRecipient: $result->residueRecipient,
            residueShare: $result->residueShare,
            residueAmountSen: $result->residueAmountSen,
            netEstateSen: $result->netEstateSen,
            trace: $trace,
            sourceIds: $result->sourceIds,
        );
    }

    /**
     * PRD §27 — builds the ordered calculation trace from an already-
     * assembled result, in ONE place regardless of which branch of
     * calculateNormalized() produced it (same reasoning as the single
     * disqualified-heir merge point above). Mechanical: every entry here
     * restates a decision the engine already made (via ruleIds/status/
     * method), it never makes a new one.
     *
     * @param  HeirResult[]  $heirs
     * @param  HeirResult[]  $blockedHeirs
     * @return TraceEntry[]
     */
    private static function buildTrace(CalculationInput $input, array $heirs, array $blockedHeirs, ?string $residueRecipient, ?Rational $residueShare): array
    {
        $trace = [];
        $sequence = 1;

        $trace[] = new TraceEntry(
            sequence: $sequence++,
            stage: 'INPUT',
            messageKey: 'trace.input',
            data: ['deceasedGender' => $input->deceasedGender->value, 'heirCounts' => $input->heirCounts],
        );

        foreach ($blockedHeirs as $heir) {
            $isImpediment = $heir->status === HeirStatus::DISQUALIFIED;
            $trace[] = new TraceEntry(
                sequence: $sequence++,
                stage: $isImpediment ? 'IMPEDIMENT' : 'HIJAB',
                messageKey: $isImpediment ? 'trace.impediment.disqualified' : 'trace.hijab.blocked',
                ruleId: $heir->ruleIds[0] ?? null,
                data: array_filter([
                    'heirType' => $heir->heirType->value,
                    'blockedBy' => $heir->blockedBy?->value,
                ], fn ($v) => $v !== null),
            );
        }

        foreach ($heirs as $heir) {
            $stage = match (true) {
                $heir->method === ShareMethod::FARD => 'FARD',
                $heir->method === ShareMethod::FARD_PLUS_ASABAH => 'FARD_ASABAH',
                in_array($heir->method, [ShareMethod::ASABAH_BI_AL_NAFSI, ShareMethod::ASABAH_BI_AL_GHAIRI, ShareMethod::ASABAH_MA_AL_GHAIRI], true) => 'ASABAH',
                default => 'SPECIAL',
            };
            $trace[] = new TraceEntry(
                sequence: $sequence++,
                stage: $stage,
                messageKey: "trace.{$stage}.assigned",
                ruleId: $heir->ruleIds[0] ?? null,
                data: [
                    'heirType' => $heir->heirType->value,
                    'finalShare' => $heir->finalShare?->toDisplayString(),
                ],
            );
        }

        if ($residueRecipient !== null) {
            $trace[] = new TraceEntry(
                sequence: $sequence++,
                stage: 'RESIDUE',
                messageKey: 'trace.residue.allocated',
                data: ['recipient' => $residueRecipient, 'share' => $residueShare?->toDisplayString()],
            );
        }

        $trace[] = new TraceEntry(
            sequence: $sequence,
            stage: 'VALIDATION',
            messageKey: 'trace.validation.conserved',
        );

        return $trace;
    }

    /**
     * Everything after impediment resolution (PRD §23 steps 7+), operating
     * on $input's heirCounts which already excludes confirmed-disqualified
     * entries (CalculationInput's constructor). Kept as its own method so
     * calculate() has exactly one place that merges disqualified heirs back
     * into the result, regardless of which branch below produced it.
     */
    private static function calculateNormalized(CalculationInput $input, RuleProfile $profile): CalculationResult
    {
        $facts = FactsBuilder::build($input);

        if (self::hasSonsChildScopeConflict($facts)) {
            return new CalculationResult(
                status: CalculationStatus::UNSUPPORTED_CASE,
                profile: $profile->key,
                profileVersion: $profile->version,
                warnings: ["Son's son/son's daughter combined with a father, paternal grandfather, or any sibling is not yet supported — only the isolated and daughter-combined patterns (spouse/mother/grandmother/son's-son/son's-daughter/daughter) are verified by this engine version (PRD §12.7, ADR-055 slice 1 + ADR-059 slice 2)."],
            );
        }

        if (self::isAkdariyyahPattern($input, $facts)) {
            if (! $profile->akdariyyahEnabled) {
                return new CalculationResult(
                    status: CalculationStatus::REVIEW_REQUIRED,
                    profile: $profile->key,
                    profileVersion: $profile->version,
                    caseFlags: [SpecialCase::AKDARIYYAH->value],
                    warnings: ['Akdariyyah pattern detected — production disabled pending qualified Syariah sign-off (PRD §18.3).'],
                );
            }

            return self::buildAkdariyyahResult($profile, $facts, $input->netEstateSen);
        }

        if (self::isGrandfatherBrotherOnlyMuqasamahCase($input, $facts)) {
            return self::buildGrandfatherMuqasamahResult($profile, $facts, $input->netEstateSen);
        }

        if (! $facts->hasPaternalGrandfather && self::hasSiblingTierConflict($facts)) {
            return new CalculationResult(
                status: CalculationStatus::UNSUPPORTED_CASE,
                profile: $profile->key,
                profileVersion: $profile->version,
                warnings: ['Full and paternal siblings coexisting is not yet supported — the priority interaction between them is not modelled by this engine version.'],
            );
        }

        if (self::hasGrandfatherSiblingConflict($facts)) {
            return new CalculationResult(
                status: CalculationStatus::REVIEW_REQUIRED,
                profile: $profile->key,
                profileVersion: $profile->version,
                warnings: ['Paternal grandfather coexists with a sibling in a shape this engine version does not yet compute for real (a sister is involved, or other fard heirs are also present — PRD §15.3), so it is not silently guessed.'],
            );
        }

        if (self::isMusytarikahPattern($facts)) {
            return self::buildMusytarikahResult($profile, $facts, $input->netEstateSen);
        }

        if (self::isUmariyyatainPattern($input, $facts)) {
            return self::buildUmariyyatainResult($profile, $input, $input->netEstateSen);
        }

        $blockedHeirs = HijabResolver::resolve($input, $facts);
        $fardShares = FardResolver::resolve($facts);

        // docs/adr.md ADR-059 — research scenario 4: 2+ daughters exhaust the
        // female-descendant fardu pool, so son's daughter(s) get zero. Record
        // the outcome here (before the Aul/normal branch split) so both paths
        // surface it — never hide blocked heirs (PRD §28.5). Computation is
        // pure arithmetic exhaustion, not a hijab branch (research §8).
        if (FardResolver::sonsDaughterPoolExhausted($facts)) {
            $blockedHeirs[] = new HeirResult(
                heirType: HeirType::SONS_DAUGHTER,
                status: HeirStatus::BLOCKED,
                finalShare: Rational::zero(),
                blockedBy: HeirType::DAUGHTER,
                ruleIds: [FardResolver::RULE_SONS_DAUGHTER_EXHAUSTED],
            );
        }

        $fardTotal = Rational::zero();
        foreach ($fardShares as $fardShare) {
            $fardTotal = $fardTotal->add($fardShare->share);
        }

        if ($fardTotal->compare(Rational::one()) > 0) {
            return self::buildAulResult($profile, $fardShares, $fardTotal, $blockedHeirs, $input->netEstateSen);
        }

        return self::buildNormalResult($profile, $facts, $fardShares, $fardTotal, $blockedHeirs, $input->netEstateSen);
    }

    private static function buildAkdariyyahResult(RuleProfile $profile, Facts $facts, ?int $netEstateSen): CalculationResult
    {
        $sisterType = $facts->fullSisterCount > 0 ? HeirType::FULL_SISTER : HeirType::PATERNAL_SISTER;

        $heirs = [
            new HeirResult(HeirType::HUSBAND, HeirStatus::ELIGIBLE, ShareMethod::SPECIAL, finalShare: Rational::of(9, 27), ruleIds: ['SPECIAL-AKDARIYYAH-HUSBAND-001']),
            new HeirResult(HeirType::MOTHER, HeirStatus::ELIGIBLE, ShareMethod::SPECIAL, finalShare: Rational::of(6, 27), ruleIds: ['SPECIAL-AKDARIYYAH-MOTHER-001']),
            new HeirResult(HeirType::PATERNAL_GRANDFATHER, HeirStatus::ELIGIBLE, ShareMethod::SPECIAL, finalShare: Rational::of(8, 27), ruleIds: ['SPECIAL-AKDARIYYAH-GRANDFATHER-001']),
            new HeirResult($sisterType, HeirStatus::ELIGIBLE, ShareMethod::SPECIAL, finalShare: Rational::of(4, 27), ruleIds: ['SPECIAL-AKDARIYYAH-SISTER-001']),
        ];

        return new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: $profile->key,
            profileVersion: $profile->version,
            heirs: $heirs,
            caseFlags: [SpecialCase::AKDARIYYAH->value],
            netEstateSen: $netEstateSen,
        );
    }

    /**
     * PRD §15.2/§15.4-§15.6, verified against FT-009/FT-010/FT-011 (Mu'adah)
     * exactly. Grandfather "participates as if a brother" — the muqasamah
     * pool is grandfather + every full/paternal brother present, compared
     * against the fixed 1/3-of-total alternative. Whichever tier is
     * present takes the residue; if both tiers coexist, the paternal tier
     * was only "temporarily counted" for the comparison and gets nothing
     * once the full tier reclaims normal priority (§15.5/§15.6).
     */
    private static function buildGrandfatherMuqasamahResult(RuleProfile $profile, Facts $facts, ?int $netEstateSen): CalculationResult
    {
        $poolCount = 1 + $facts->fullBrotherCount + $facts->paternalBrotherCount;
        $muqasamahShare = Rational::of(1, $poolCount);
        $fixedShare = Rational::of(1, 3);
        $grandfatherShare = $muqasamahShare->compare($fixedShare) >= 0 ? $muqasamahShare : $fixedShare;

        $residue = Rational::one()->subtract($grandfatherShare);

        $heirs = [
            new HeirResult(HeirType::PATERNAL_GRANDFATHER, HeirStatus::ELIGIBLE, ShareMethod::SPECIAL, finalShare: $grandfatherShare, ruleIds: ['SPECIAL-GRANDFATHER-SIBLINGS-MUQASAMAH-001']),
        ];
        $blockedHeirs = [];

        if ($facts->fullBrotherCount > 0) {
            $heirs[] = new HeirResult(HeirType::FULL_BROTHER, HeirStatus::ELIGIBLE, ShareMethod::ASABAH_BI_AL_NAFSI, finalShare: $residue, ruleIds: ['SPECIAL-GRANDFATHER-SIBLINGS-RESIDUE-001']);
            if ($facts->paternalBrotherCount > 0) {
                $blockedHeirs[] = new HeirResult(HeirType::PATERNAL_BROTHER, HeirStatus::BLOCKED, finalShare: Rational::zero(), blockedBy: HeirType::FULL_BROTHER, ruleIds: [HijabResolver::RULE_SIBLING_BLOCKED_BY_FATHER]);
            }
        } else {
            $heirs[] = new HeirResult(HeirType::PATERNAL_BROTHER, HeirStatus::ELIGIBLE, ShareMethod::ASABAH_BI_AL_NAFSI, finalShare: $residue, ruleIds: ['SPECIAL-GRANDFATHER-SIBLINGS-RESIDUE-001']);
        }

        $caseFlags = ($facts->fullBrotherCount > 0 && $facts->paternalBrotherCount > 0) ? [SpecialCase::MUADAH->value] : [];

        return new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: $profile->key,
            profileVersion: $profile->version,
            heirs: $heirs,
            blockedHeirs: $blockedHeirs,
            caseFlags: $caseFlags,
            netEstateSen: $netEstateSen,
        );
    }

    /**
     * PRD §17.2: the full-sibling group joins the maternal-sibling group in
     * the fixed 1/3 pool, divided equally per person (no 2:1 weighting even
     * between a full brother and full sister). Husband and mother/grandmother
     * keep their ordinary fard shares — reused from FardResolver rather than
     * recomputed, since only the sibling pool's treatment is special.
     */
    private static function buildMusytarikahResult(RuleProfile $profile, Facts $facts, ?int $netEstateSen): CalculationResult
    {
        $heirs = [];
        foreach (FardResolver::resolve($facts) as $fardShare) {
            if (in_array($fardShare->heirType, [HeirType::HUSBAND, HeirType::MOTHER, HeirType::PATERNAL_GRANDMOTHER, HeirType::MATERNAL_GRANDMOTHER], true)) {
                $heirs[] = new HeirResult(
                    heirType: $fardShare->heirType,
                    status: HeirStatus::ELIGIBLE,
                    method: ShareMethod::FARD,
                    originalShare: $fardShare->share,
                    finalShare: $fardShare->share,
                    ruleIds: [$fardShare->ruleId],
                );
            }
        }

        $poolMembers = $facts->maternalBrotherCount + $facts->maternalSisterCount + $facts->fullBrotherCount + $facts->fullSisterCount;
        $perPerson = Rational::of(1, 3)->divide(Rational::of($poolMembers, 1));

        foreach ([
            [HeirType::MATERNAL_BROTHER, $facts->maternalBrotherCount],
            [HeirType::MATERNAL_SISTER, $facts->maternalSisterCount],
            [HeirType::FULL_BROTHER, $facts->fullBrotherCount],
            [HeirType::FULL_SISTER, $facts->fullSisterCount],
        ] as [$type, $count]) {
            if ($count > 0) {
                $heirs[] = new HeirResult(
                    heirType: $type,
                    status: HeirStatus::ELIGIBLE,
                    method: ShareMethod::SPECIAL,
                    finalShare: $perPerson->multiply(Rational::of($count, 1)),
                    ruleIds: ['SPECIAL-MUSYTARIKAH-POOL-001'],
                );
            }
        }

        return new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: $profile->key,
            profileVersion: $profile->version,
            heirs: $heirs,
            caseFlags: [SpecialCase::MUSYTARIKAH->value],
            netEstateSen: $netEstateSen,
        );
    }

    /**
     * PRD §16: mother gets 1/3 of the RESIDUE after the spouse's normal fard
     * share (not 1/3 of the total), father takes whatever's left. This
     * differs from the normal mother/father formulas, which is exactly why
     * the trigger must be detected before they run.
     */
    private static function buildUmariyyatainResult(RuleProfile $profile, CalculationInput $input, ?int $netEstateSen): CalculationResult
    {
        $spouseType = $input->countOf(HeirType::HUSBAND) > 0 ? HeirType::HUSBAND : HeirType::WIFE;
        $spouseShare = $spouseType === HeirType::HUSBAND ? Rational::of(1, 2) : Rational::of(1, 4);
        $spouseRule = $spouseType === HeirType::HUSBAND ? FardResolver::RULE_HUSBAND_NORMAL : FardResolver::RULE_WIFE_NORMAL;

        $residueAfterSpouse = Rational::one()->subtract($spouseShare);
        $motherShare = Rational::of(1, 3)->multiply($residueAfterSpouse);
        $fatherShare = $residueAfterSpouse->subtract($motherShare);

        $heirs = [
            new HeirResult($spouseType, HeirStatus::ELIGIBLE, ShareMethod::FARD, $spouseShare, $spouseShare, ruleIds: [$spouseRule]),
            new HeirResult(HeirType::MOTHER, HeirStatus::ELIGIBLE, ShareMethod::SPECIAL, finalShare: $motherShare, ruleIds: ['SPECIAL-UMARIYYATAIN-MOTHER-001']),
            new HeirResult(HeirType::FATHER, HeirStatus::ELIGIBLE, ShareMethod::SPECIAL, finalShare: $fatherShare, ruleIds: ['SPECIAL-UMARIYYATAIN-FATHER-001']),
        ];

        return new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: $profile->key,
            profileVersion: $profile->version,
            heirs: $heirs,
            caseFlags: [SpecialCase::UMARIYYATAIN->value],
            netEstateSen: $netEstateSen,
        );
    }

    /**
     * @param  FardShare[]  $fardShares
     * @param  HeirResult[]  $blockedHeirs
     */
    private static function buildAulResult(RuleProfile $profile, array $fardShares, Rational $fardTotal, array $blockedHeirs, ?int $netEstateSen): CalculationResult
    {
        $heirs = [];
        foreach ($fardShares as $fardShare) {
            $heirs[] = new HeirResult(
                heirType: $fardShare->heirType,
                status: HeirStatus::ELIGIBLE,
                method: ShareMethod::FARD,
                originalShare: $fardShare->share,
                finalShare: $fardShare->share->divide($fardTotal),
                ruleIds: [$fardShare->ruleId, 'SPECIAL-AUL-001'],
            );
        }

        return new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: $profile->key,
            profileVersion: $profile->version,
            heirs: $heirs,
            blockedHeirs: $blockedHeirs,
            caseFlags: [SpecialCase::AUL->value],
            netEstateSen: $netEstateSen,
        );
    }

    /**
     * @param  FardShare[]  $fardShares
     * @param  HeirResult[]  $blockedHeirs
     */
    private static function buildNormalResult(RuleProfile $profile, Facts $facts, array $fardShares, Rational $fardTotal, array $blockedHeirs, ?int $netEstateSen): CalculationResult
    {
        $residue = Rational::one()->subtract($fardTotal);

        $heirs = [];
        $residueEligibleAscendant = null;

        foreach ($fardShares as $fardShare) {
            $isAscendant = $fardShare->heirType === HeirType::FATHER || $fardShare->heirType === HeirType::PATERNAL_GRANDFATHER;
            if ($isAscendant && $fardShare->canTakeResidueAsAsabah) {
                $residueEligibleAscendant = $fardShare;

                continue;
            }

            $heirs[] = new HeirResult(
                heirType: $fardShare->heirType,
                status: HeirStatus::ELIGIBLE,
                method: ShareMethod::FARD,
                originalShare: $fardShare->share,
                finalShare: $fardShare->share,
                ruleIds: [$fardShare->ruleId],
            );
        }

        $residueAbsorbed = false;

        $sonDaughterAllocation = AsabahResolver::allocateAgnaticPair(HeirType::SON, $facts->sonCount, HeirType::DAUGHTER, $facts->daughterCount, $residue);
        if ($sonDaughterAllocation !== []) {
            self::pushAgnaticPairResult(
                $heirs, $sonDaughterAllocation, HeirType::SON,
                $facts->daughterCount > 0 ? AsabahResolver::RULE_SON_DAUGHTER : AsabahResolver::RULE_SON_ALONE,
                AsabahResolver::RULE_SON_DAUGHTER,
            );
            $residueAbsorbed = true;
        }

        // ADR-055 slice 1, PRD §12.7 research scenarios 5-6 (Tier A). Gated
        // on sonsSonCount specifically, not sonsDaughterCount too — a son's
        // daughter WITHOUT a son's son is a pure fard heir (FardResolver
        // above already gave her 1/2 or 2/3), never asabah on her own, same
        // asymmetry as DAUGHTER vs SON+DAUGHTER. Only reachable when SON is
        // absent (hasSonsChildScopeConflict() doesn't exclude SON+son's-
        // child — HijabResolver's block handles that instead), so this
        // never double-fires against $sonDaughterAllocation above.
        if (! $residueAbsorbed && $facts->sonsSonCount > 0) {
            $allocation = AsabahResolver::allocateAgnaticPair(HeirType::SONS_SON, $facts->sonsSonCount, HeirType::SONS_DAUGHTER, $facts->sonsDaughterCount, $residue);
            self::pushAgnaticPairResult(
                $heirs, $allocation, HeirType::SONS_SON,
                $facts->sonsDaughterCount > 0 ? AsabahResolver::RULE_SONS_SON_DAUGHTER : AsabahResolver::RULE_SONS_SON_ALONE,
                AsabahResolver::RULE_SONS_SON_DAUGHTER,
            );
            $residueAbsorbed = true;
        }

        $agnaticSiblingBlocked = FardResolver::isAgnaticSiblingBlocked($facts);

        if (! $residueAbsorbed && ! $agnaticSiblingBlocked) {
            if ($facts->fullBrotherCount > 0) {
                $allocation = AsabahResolver::allocateAgnaticPair(HeirType::FULL_BROTHER, $facts->fullBrotherCount, HeirType::FULL_SISTER, $facts->fullSisterCount, $residue);
                self::pushAgnaticPairResult($heirs, $allocation, HeirType::FULL_BROTHER, AsabahResolver::RULE_FULL_BROTHER_ALONE, AsabahResolver::RULE_FULL_SIBLING_PAIR);
                $residueAbsorbed = true;
            } elseif ($facts->paternalBrotherCount > 0) {
                $allocation = AsabahResolver::allocateAgnaticPair(HeirType::PATERNAL_BROTHER, $facts->paternalBrotherCount, HeirType::PATERNAL_SISTER, $facts->paternalSisterCount, $residue);
                self::pushAgnaticPairResult($heirs, $allocation, HeirType::PATERNAL_BROTHER, AsabahResolver::RULE_PATERNAL_BROTHER_ALONE, AsabahResolver::RULE_PATERNAL_SIBLING_PAIR);
                $residueAbsorbed = true;
            } elseif ($facts->sonCount === 0 && $facts->daughterCount > 0 && $facts->fullSisterCount > 0) {
                $heirs[] = new HeirResult(
                    heirType: HeirType::FULL_SISTER,
                    status: HeirStatus::ELIGIBLE,
                    method: ShareMethod::ASABAH_MA_AL_GHAIRI,
                    finalShare: $residue,
                    ruleIds: [AsabahResolver::RULE_FULL_SISTER_MA_AL_GHAIRI],
                );
                $residueAbsorbed = true;
            } elseif ($facts->sonCount === 0 && $facts->daughterCount > 0 && $facts->paternalSisterCount > 0) {
                $heirs[] = new HeirResult(
                    heirType: HeirType::PATERNAL_SISTER,
                    status: HeirStatus::ELIGIBLE,
                    method: ShareMethod::ASABAH_MA_AL_GHAIRI,
                    finalShare: $residue,
                    ruleIds: [AsabahResolver::RULE_PATERNAL_SISTER_MA_AL_GHAIRI],
                );
                $residueAbsorbed = true;
            }
        }

        $residueRecipient = null;
        $residueShare = null;

        if ($residueEligibleAscendant !== null) {
            if ($residueAbsorbed || $residue->isZero()) {
                $heirs[] = new HeirResult(
                    heirType: $residueEligibleAscendant->heirType,
                    status: HeirStatus::ELIGIBLE,
                    method: $residueEligibleAscendant->share->isZero() ? ShareMethod::ASABAH_BI_AL_NAFSI : ShareMethod::FARD,
                    originalShare: $residueEligibleAscendant->share,
                    finalShare: $residueEligibleAscendant->share,
                    ruleIds: [$residueEligibleAscendant->ruleId],
                );
            } else {
                $finalShare = $residueEligibleAscendant->share->add($residue);
                $heirs[] = new HeirResult(
                    heirType: $residueEligibleAscendant->heirType,
                    status: HeirStatus::ELIGIBLE,
                    method: $residueEligibleAscendant->share->isZero() ? ShareMethod::ASABAH_BI_AL_NAFSI : ShareMethod::FARD_PLUS_ASABAH,
                    originalShare: $residueEligibleAscendant->share,
                    finalShare: $finalShare,
                    ruleIds: [$residueEligibleAscendant->ruleId],
                );
                $residueAbsorbed = true;
            }
        }

        if (! $residueAbsorbed && ! $residue->isZero()) {
            $allocation = $profile->residuePolicy->allocate($residue, $heirs);
            $residueRecipient = $allocation->recipient;
            $residueShare = $allocation->share;
        }

        return new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: $profile->key,
            profileVersion: $profile->version,
            heirs: $heirs,
            blockedHeirs: $blockedHeirs,
            residueRecipient: $residueRecipient,
            residueShare: $residueShare,
            netEstateSen: $netEstateSen,
        );
    }

    /**
     * @param  HeirResult[]  $heirs
     * @param  array<string, Rational>  $allocation
     */
    private static function pushAgnaticPairResult(array &$heirs, array $allocation, HeirType $maleType, string $aloneRuleId, string $pairRuleId): void
    {
        $ruleId = count($allocation) > 1 ? $pairRuleId : $aloneRuleId;
        foreach ($allocation as $typeValue => $share) {
            $isMale = $typeValue === $maleType->value;
            $heirs[] = new HeirResult(
                heirType: HeirType::from($typeValue),
                status: HeirStatus::ELIGIBLE,
                method: $isMale ? ShareMethod::ASABAH_BI_AL_NAFSI : ShareMethod::ASABAH_BI_AL_GHAIRI,
                finalShare: $share,
                ruleIds: [$ruleId],
            );
        }
    }

    /**
     * PRD §9 "Rule" / §13.1, ADR-060 #4: a DISPUTED or UNKNOWN high-impact
     * fact blocks the WHOLE calculation, not just that heir's share —
     * checked before anything else so the engine never computes a result
     * "around" an unresolved fact (FT-022). Covers both input shapes:
     *
     * - aggregate entries: a declared impediment with DISPUTED/UNKNOWN
     *   determination (the historical check, §13.1);
     * - named persons (ADR-060): religion/lineage DISPUTED/UNKNOWN, alive
     *   UNKNOWN, or an impediment with DISPUTED/UNKNOWN determination.
     *
     * Returns a human-readable warning (in BM, matching the app's voice),
     * or null when every fact is settled.
     */
    private static function firstUnresolvedFact(CalculationInput $input): ?string
    {
        foreach ($input->heirs as $heir) {
            if ($heir->impedimentDetermination === ImpedimentDetermination::DISPUTED
                || $heir->impedimentDetermination === ImpedimentDetermination::UNKNOWN) {
                return "{$heir->type->value} has a declared {$heir->impedimentType->value} impediment with determination {$heir->impedimentDetermination->value} — only CONFIRMED_BY_AUTHORITY can automatically disqualify (PRD §13.1). No final share is issued based on a guess.";
            }
        }

        foreach ($input->namedHeirs as $named) {
            $unresolved = match (true) {
                $named->religionStatus === ReligionStatus::DISPUTED || $named->religionStatus === ReligionStatus::UNKNOWN => "status agama (religion) {$named->religionStatus->value}",
                $named->lineageStatus === LineageStatus::DISPUTED || $named->lineageStatus === LineageStatus::UNKNOWN => "status nasab (lineage) {$named->lineageStatus->value}",
                $named->aliveAtDeath === AliveAtDeathStatus::UNKNOWN => 'status hidup (alive_at_death) UNKNOWN',
                $named->impedimentDetermination === ImpedimentDetermination::DISPUTED
                    || $named->impedimentDetermination === ImpedimentDetermination::UNKNOWN => "impediment {$named->impedimentType->value} dengan determination {$named->impedimentDetermination->value}",
                default => null,
            };

            if ($unresolved !== null) {
                $who = $named->name ?? $named->type->value;

                return "{$who} ({$named->type->value}) mempunyai {$unresolved} — hanya fakta CONFIRMED_BY_AUTHORITY boleh mengubah hak warisan secara automatik (PRD §9/§13.1). Tiada bahagian dikeluarkan berdasarkan tekaan.";
            }
        }

        return null;
    }

    /**
     * PRD §13.1/§13.2 + ADR-060 #7/#8: a CONFIRMED_BY_AUTHORITY fact
     * disqualifies that entry/person with a zero share (FT-021). Covers
     * both input shapes:
     *
     * - aggregate entries: a declared confirmed impediment (§13.1);
     * - named persons (ADR-060 #8): religion NON_MUSLIM maps to the same
     *   DIFFERENT_RELIGION disqualification rule (PRD §13.2 — a non-Muslim
     *   does not inherit a Muslim deceased's faraid estate); a confirmed
     *   impediment on the person's row disqualifies via its own rule.
     *
     * Callers must already have excluded these entries/persons from the
     * count facts the rest of the engine reasons about — CalculationInput's
     * heirCounts does this by construction (aggregate entries with a
     * declared impediment, and named persons that are not "eligible"), so
     * "the remaining estate recalculates using the active profile" (FT-021)
     * falls out naturally rather than needing special handling per resolver.
     *
     * @return HeirResult[]
     */
    private static function resolveConfirmedImpediments(CalculationInput $input): array
    {
        $disqualified = [];
        foreach ($input->heirs as $heir) {
            if ($heir->impedimentDetermination !== ImpedimentDetermination::CONFIRMED_BY_AUTHORITY) {
                continue;
            }
            $disqualified[] = new HeirResult(
                heirType: $heir->type,
                status: HeirStatus::DISQUALIFIED,
                finalShare: Rational::zero(),
                ruleIds: ["IMPEDIMENT-{$heir->impedimentType->value}-DISQUALIFIED-001"],
            );
        }

        foreach ($input->namedHeirs as $named) {
            if ($named->religionStatus === ReligionStatus::NON_MUSLIM) {
                $disqualified[] = new HeirResult(
                    heirType: $named->type,
                    status: HeirStatus::DISQUALIFIED,
                    finalShare: Rational::zero(),
                    ruleIds: ['IMPEDIMENT-DIFFERENT_RELIGION-DISQUALIFIED-001'],
                    name: $named->name,
                );
            }
            if ($named->impedimentDetermination === ImpedimentDetermination::CONFIRMED_BY_AUTHORITY) {
                $disqualified[] = new HeirResult(
                    heirType: $named->type,
                    status: HeirStatus::DISQUALIFIED,
                    finalShare: Rational::zero(),
                    ruleIds: ["IMPEDIMENT-{$named->impedimentType->value}-DISQUALIFIED-001"],
                    name: $named->name,
                );
            }
        }

        return $disqualified;
    }

    /**
     * docs/adr.md ADR-060 #11 — expand the engine's grouped-by-type result
     * into per-individual HeirResults for named mode. Each eligible named
     * person of a type shares that type's class-level share equally (the
     * engine computes type-level shares — e.g. all WIFE get 1/8 collectively
     * — and every person of the same type in faraid is equal within their
     * class). The type-level original/final shares are divided by the number
     * of eligible named persons of that type, and each resulting HeirResult
     * carries the person's name.
     *
     * Quick mode (namedHeirs empty) is a pass-through. Disqualified named
     * persons are NOT in heirCounts by construction (CalculationInput), so
     * they never appear here — resolveConfirmedImpediments already emitted
     * them as per-person DISQUALIFIED HeirResults with names.
     */
    private static function expandNamedPersons(CalculationInput $input, CalculationResult $result): CalculationResult
    {
        if ($input->namedHeirs === []) {
            return $result;
        }

        // Eligible named persons grouped by type — heirCounts already summed
        // exactly these (CalculationInput::isEligibleNamedPerson), so the
        // count per type here matches what the engine computed for.
        $eligibleByType = [];
        foreach ($input->namedHeirs as $named) {
            if (CalculationInput::isEligibleNamedPerson($named)) {
                $eligibleByType[$named->type->value][] = $named;
            }
        }

        $expandHeirs = function (array $heirs) use ($eligibleByType): array {
            $expanded = [];
            foreach ($heirs as $heir) {
                $persons = $eligibleByType[$heir->heirType->value] ?? [];
                if ($persons === []) {
                    // Type not present as eligible named persons (e.g. a
                    // mixed case, or a disqualified-only type) — keep the
                    // grouped result untouched.
                    $expanded[] = $heir;

                    continue;
                }

                $count = count($persons);
                $divisor = Rational::of($count, 1);

                foreach ($persons as $person) {
                    $expanded[] = new HeirResult(
                        heirType: $person->type,
                        status: $heir->status,
                        method: $heir->method,
                        originalShare: $heir->originalShare !== null ? $heir->originalShare->divide($divisor) : null,
                        finalShare: $heir->finalShare !== null ? $heir->finalShare->divide($divisor) : null,
                        blockedBy: $heir->blockedBy,
                        ruleIds: $heir->ruleIds,
                        explanationKeys: $heir->explanationKeys,
                        amountSen: $heir->amountSen,
                        name: $person->name,
                    );
                }
            }

            return $expanded;
        };

        return new CalculationResult(
            status: $result->status,
            profile: $result->profile,
            profileVersion: $result->profileVersion,
            heirs: $expandHeirs($result->heirs),
            blockedHeirs: $expandHeirs($result->blockedHeirs),
            caseFlags: $result->caseFlags,
            assumptions: $result->assumptions,
            warnings: $result->warnings,
            residueRecipient: $result->residueRecipient,
            residueShare: $result->residueShare,
            residueAmountSen: $result->residueAmountSen,
            netEstateSen: $result->netEstateSen,
            trace: $result->trace,
            sourceIds: $result->sourceIds,
        );
    }

    /**
     * @return HeirType[]
     */
    private static function unsupportedHeirTypes(CalculationInput $input): array
    {
        $unsupported = [];
        foreach (HeirType::cases() as $type) {
            if (in_array($type, self::SUPPORTED_TYPES, true)) {
                continue;
            }
            if ($input->countOf($type) > 0) {
                $unsupported[] = $type;
            }
        }

        return $unsupported;
    }

    /**
     * ADR-055 slice 1 + ADR-059 slice 2 — the daughter interaction is now
     * verified and built (research scenarios 3/4/5), so `daughterCount` was
     * removed from the conflict set (ADR-059). FATHER/PATERNAL_GRANDFATHER
     * coexisting would still need resolveAscendantMale() (FardResolver) to
     * treat a son's son as a "male descendant" for the ascendant's own
     * fixed-vs-residue distinction — not verified/built. Full/paternal/
     * maternal siblings coexisting would need HijabResolver's own
     * sibling-blocked-by-son check extended to treat a son's son as an
     * equally-blocking nearer male descendant — same reason. Each of these
     * is a real correctness risk if left unguarded (silently wrong, not just
     * unsupported), not merely an unverified nice-to-have — see docs/adr.md
     * ADR-055/ADR-059 for the full reasoning.
     */
    private static function hasSonsChildScopeConflict(Facts $facts): bool
    {
        if ($facts->sonsSonCount === 0 && $facts->sonsDaughterCount === 0) {
            return false;
        }

        return $facts->hasFather
            || $facts->hasPaternalGrandfather
            || $facts->fullBrotherCount > 0 || $facts->fullSisterCount > 0
            || $facts->paternalBrotherCount > 0 || $facts->paternalSisterCount > 0
            || $facts->maternalBrotherCount > 0 || $facts->maternalSisterCount > 0;
    }

    private static function hasSiblingTierConflict(Facts $facts): bool
    {
        $hasFullTier = $facts->fullBrotherCount > 0 || $facts->fullSisterCount > 0;
        $hasPaternalTier = $facts->paternalBrotherCount > 0 || $facts->paternalSisterCount > 0;

        return $hasFullTier && $hasPaternalTier;
    }

    private static function hasGrandfatherSiblingConflict(Facts $facts): bool
    {
        if ($facts->hasFather || ! $facts->hasPaternalGrandfather) {
            return false;
        }

        return $facts->fullBrotherCount > 0 || $facts->fullSisterCount > 0
            || $facts->paternalBrotherCount > 0 || $facts->paternalSisterCount > 0;
    }

    /**
     * PRD §15.2's "without other fard heirs" branch — the only grandfather
     * + sibling shape this session has verified numbers for. No sisters
     * (§15.4's sister-inclusion in the muqasamah pool is undocumented by
     * any golden test), and nothing else in the case at all.
     */
    private static function isGrandfatherBrotherOnlyMuqasamahCase(CalculationInput $input, Facts $facts): bool
    {
        if ($facts->hasFather || ! $facts->hasPaternalGrandfather) {
            return false;
        }

        if ($facts->fullSisterCount > 0 || $facts->paternalSisterCount > 0) {
            return false;
        }

        $siblingCount = $facts->fullBrotherCount + $facts->paternalBrotherCount;
        if ($siblingCount === 0) {
            return false;
        }

        return array_sum($input->heirCounts) === 1 + $siblingCount;
    }

    private static function isMusytarikahPattern(Facts $facts): bool
    {
        if (! $facts->hasHusband || $facts->hasFather || $facts->hasPaternalGrandfather || $facts->hasQualifyingDescendant()) {
            return false;
        }

        if ($facts->paternalBrotherCount > 0 || $facts->paternalSisterCount > 0) {
            return false;
        }

        $hasMotherOrGrandmother = $facts->hasMother || $facts->hasPaternalGrandmother || $facts->hasMaternalGrandmother;
        $maternalSiblingCount = $facts->maternalBrotherCount + $facts->maternalSisterCount;

        return $hasMotherOrGrandmother && $maternalSiblingCount >= 2 && $facts->fullBrotherCount >= 1;
    }

    private static function isUmariyyatainPattern(CalculationInput $input, Facts $facts): bool
    {
        if ($facts->hasQualifyingDescendant() || ! $facts->hasMother || ! $facts->hasFather) {
            return false;
        }

        $spouseCount = $input->countOf(HeirType::HUSBAND) + $input->countOf(HeirType::WIFE);
        if ($spouseCount === 0) {
            return false;
        }

        // "No other heir altering the canonical case" (PRD §16.1/§16.2) — only spouse + mother + father present.
        return array_sum($input->heirCounts) === $spouseCount + 2;
    }

    private static function isAkdariyyahPattern(CalculationInput $input, Facts $facts): bool
    {
        if (! $facts->hasHusband || ! $facts->hasMother || ! $facts->hasPaternalGrandfather || $facts->hasFather) {
            return false;
        }

        $sisterCount = $facts->fullSisterCount + $facts->paternalSisterCount;
        if ($sisterCount !== 1 || $facts->fullBrotherCount > 0 || $facts->paternalBrotherCount > 0) {
            return false;
        }

        // No other heir — husband + mother + grandfather + exactly one sister (PRD §18.2).
        return array_sum($input->heirCounts) === 4;
    }
}
