<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\AliveAtDeathStatus;
use App\Faraid\Domain\CalculationInput;
use App\Faraid\Domain\CalculationResult;
use App\Faraid\Domain\CalculationStatus;
use App\Faraid\Domain\DeceasedGender;
use App\Faraid\Domain\FaraidEngine;
use App\Faraid\Domain\HeirInput;
use App\Faraid\Domain\HeirStatus;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\ImpedimentDetermination;
use App\Faraid\Domain\ImpedimentType;
use App\Faraid\Domain\Invariants;
use App\Faraid\Domain\LineageStatus;
use App\Faraid\Domain\NamedHeirInput;
use App\Faraid\Domain\Rational;
use App\Faraid\Domain\ReligionStatus;
use App\Faraid\Domain\ResiduePolicy\SelangorBaitulmalResiduePolicy;
use App\Faraid\Domain\RuleProfile;
use App\Faraid\Domain\ShareMethod;
use App\Faraid\Profiles\SelangorMaisSyafiiV1;
use PHPUnit\Framework\TestCase;

class FaraidEngineTest extends TestCase
{
    private function calculate(DeceasedGender $gender, array $heirs, ?int $netEstateSen = null): CalculationResult
    {
        return FaraidEngine::calculate(
            new CalculationInput($gender, $heirs, $netEstateSen),
            SelangorMaisSyafiiV1::make(),
        );
    }

    private function shareFor(CalculationResult $result, HeirType $type): ?Rational
    {
        foreach ($result->heirs as $heir) {
            if ($heir->heirType === $type) {
                return $heir->finalShare;
            }
        }

        return null;
    }

    private function blockedEntryFor(CalculationResult $result, HeirType $type): mixed
    {
        foreach ($result->blockedHeirs as $heir) {
            if ($heir->heirType === $type) {
                return $heir;
            }
        }

        return null;
    }

    /**
     * FT-001: wife 1/8, son+daughter share the 7/8 residue 2:1.
     */
    public function test_ft001_wife_son_daughter(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::WIFE, 1),
            new HeirInput(HeirType::SON, 1),
            new HeirInput(HeirType::DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::WIFE)->equals(Rational::of(1, 8)));
        $this->assertTrue($this->shareFor($result, HeirType::SON)->equals(Rational::of(7, 12)));
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(7, 24)));
        $this->assertNull($result->residueRecipient);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-004: daughter only, Selangor profile — residue to Baitulmal.
     */
    public function test_ft004_daughter_only(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(1, 2)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-005: husband + mother only, Selangor profile — residue to Baitulmal.
     */
    public function test_ft005_husband_mother(): void
    {
        $result = $this->calculate(DeceasedGender::FEMALE, [
            new HeirInput(HeirType::HUSBAND, 1),
            new HeirInput(HeirType::MOTHER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::HUSBAND)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 3)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(1, 6)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-007: 2 daughters + husband + father + mother — 'Aul from asal
     * masalah 12 to 15.
     */
    public function test_ft007_aul(): void
    {
        $result = $this->calculate(DeceasedGender::FEMALE, [
            new HeirInput(HeirType::DAUGHTER, 2),
            new HeirInput(HeirType::HUSBAND, 1),
            new HeirInput(HeirType::FATHER, 1),
            new HeirInput(HeirType::MOTHER, 1),
        ]);

        $this->assertContains('AUL', $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(8, 15)));
        $this->assertTrue($this->shareFor($result, HeirType::HUSBAND)->equals(Rational::of(3, 15)));
        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::of(2, 15)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(2, 15)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-015: daughter + mother + father — father gets 1/6 fixed + 1/6
     * residue = 1/3.
     */
    public function test_ft015_daughter_mother_father(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 1),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::FATHER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 6)));
        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::of(1, 3)));
        $this->assertNull($result->residueRecipient);

        foreach ($result->heirs as $heir) {
            if ($heir->heirType === HeirType::FATHER) {
                $this->assertSame(ShareMethod::FARD_PLUS_ASABAH, $heir->method);
            }
        }

        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-016: two daughters + mother + father — fard shares exactly exhaust
     * the estate, father gets only his fixed 1/6 (no leftover residue).
     */
    public function test_ft016_two_daughters_mother_father(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 2),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::FATHER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(2, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 6)));
        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::of(1, 6)));
        $this->assertNull($result->residueRecipient);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-017: no eligible heirs at all — the entire estate goes to Baitulmal
     * (Selangor profile). Was verified correct via a throwaway `php -r`
     * script during ADR-049's slice-1 handoff checkpoint but never asserted
     * here — closing that gap now (docs/progress.md).
     */
    public function test_ft017_no_heirs_goes_to_baitulmal(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, []);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertSame([], $result->heirs);
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->isOne());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-018 (partial — full brother out of Gate 2 scope): son present blocks
     * father from taking any residue, he stays fixed-only.
     */
    public function test_son_present_leaves_father_fixed_only(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::WIFE, 1),
            new HeirInput(HeirType::SON, 1),
            new HeirInput(HeirType::FATHER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::of(1, 6)));

        foreach ($result->heirs as $heir) {
            if ($heir->heirType === HeirType::FATHER) {
                $this->assertSame(ShareMethod::FARD, $heir->method);
            }
            if ($heir->heirType === HeirType::SON) {
                $this->assertSame(ShareMethod::ASABAH_BI_AL_NAFSI, $heir->method);
            }
        }

        $this->assertNull($result->residueRecipient);
        $this->assertSame([], Invariants::check($result));
    }

    public function test_father_alone_takes_everything_as_asabah(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FATHER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::one()));

        foreach ($result->heirs as $heir) {
            $this->assertSame(ShareMethod::ASABAH_BI_AL_NAFSI, $heir->method);
        }

        $this->assertNull($result->residueRecipient);
        $this->assertSame([], Invariants::check($result));
    }

    public function test_son_alone_takes_everything(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SON, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::SON)->equals(Rational::one()));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-002: husband + mother + father, no descendant — mother gets 1/3 of
     * the residue after husband (not 1/3 of the total), father takes the
     * rest. Different from the normal mother/father formula (which would
     * give mother 1/3 and father 1/6 — swapped), so detecting the trigger
     * before running the normal resolvers is load-bearing correctness, not
     * just a nicety.
     */
    public function test_ft002_umariyyatain_husband(): void
    {
        $result = $this->calculate(DeceasedGender::FEMALE, [
            new HeirInput(HeirType::HUSBAND, 1),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::FATHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertContains('UMARIYYATAIN', $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::HUSBAND)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 6)));
        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::of(1, 3)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-003: wife + mother + father, no descendant.
     */
    public function test_ft003_umariyyatain_wife(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::WIFE, 1),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::FATHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertContains('UMARIYYATAIN', $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::WIFE)->equals(Rational::of(1, 4)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 4)));
        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::of(1, 2)));
        $this->assertSame([], Invariants::check($result));
    }

    public function test_descendant_present_bypasses_umariyyatain_pattern(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::WIFE, 1),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::FATHER, 1),
            new HeirInput(HeirType::SON, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
    }

    /**
     * FULL_BROTHER became supported in Gate 3 — this now exercises a type
     * still genuinely unmodelled (deeper generation), not the old Gate 2
     * boundary.
     */
    /**
     * ADR-054 #2 — the 6 remote-agnate types (nephews/uncles/cousins) stay
     * gated at SUPPORTED_TYPES entirely, unlike SONS_SON/SONS_DAUGHTER
     * (ADR-055 slice 1, now genuinely computed for the isolated case).
     */
    public function test_unmodelled_remote_agnate_heir_type_is_unsupported_case(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::WIFE, 1),
            new HeirInput(HeirType::FULL_BROTHERS_SON, 1),
        ]);

        $this->assertSame(CalculationStatus::UNSUPPORTED_CASE, $result->status);
        $this->assertNotEmpty($result->warnings);
    }

    public function test_invalid_input_is_input_error(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::HUSBAND, 1),
        ]);

        $this->assertSame(CalculationStatus::INPUT_ERROR, $result->status);
        $this->assertContains('HUSBAND_INVALID_FOR_MALE_DECEASED', $result->warnings);
    }

    public function test_net_estate_sen_is_carried_through_when_provided(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 1),
        ], 1_000_000);

        $this->assertSame(1_000_000, $result->netEstateSen);
    }

    // --- Gate 3: secondary heirs (siblings, grandparents) ---

    /**
     * FT-006: daughter + full sister — full sister becomes ASABAH_MA_AL_GHAIRI.
     */
    public function test_ft006_daughter_full_sister(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 1),
            new HeirInput(HeirType::FULL_SISTER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_SISTER)->equals(Rational::of(1, 2)));

        foreach ($result->heirs as $heir) {
            if ($heir->heirType === HeirType::FULL_SISTER) {
                $this->assertSame(ShareMethod::ASABAH_MA_AL_GHAIRI, $heir->method);
            }
        }

        $this->assertNull($result->residueRecipient);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-013: husband + 1 maternal brother, Selangor profile.
     */
    public function test_ft013_husband_one_maternal_brother(): void
    {
        $result = $this->calculate(DeceasedGender::FEMALE, [
            new HeirInput(HeirType::HUSBAND, 1),
            new HeirInput(HeirType::MATERNAL_BROTHER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::HUSBAND)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::MATERNAL_BROTHER)->equals(Rational::of(1, 6)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(1, 3)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-014: three maternal siblings, mixed sex — collectively 1/3, equal
     * per person (not 2:1). 1 brother + 2 sisters: brother 1/9, sisters
     * collectively 2/9 (i.e. 1/9 each).
     */
    public function test_ft014_three_maternal_siblings_equal_split(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::MATERNAL_BROTHER, 1),
            new HeirInput(HeirType::MATERNAL_SISTER, 2),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::MATERNAL_BROTHER)->equals(Rational::of(1, 9)));
        $this->assertTrue($this->shareFor($result, HeirType::MATERNAL_SISTER)->equals(Rational::of(2, 9)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(2, 3)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-018: wife + son + full brother — son takes the residue, full
     * brother is blocked by son, never hidden.
     */
    public function test_ft018_son_blocks_full_brother(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::WIFE, 1),
            new HeirInput(HeirType::SON, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::WIFE)->equals(Rational::of(1, 8)));
        $this->assertTrue($this->shareFor($result, HeirType::SON)->equals(Rational::of(7, 8)));

        $blocked = $this->blockedEntryFor($result, HeirType::FULL_BROTHER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirStatus::BLOCKED, $blocked->status);
        $this->assertSame(HeirType::SON, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-019: father blocks paternal grandfather — grandfather never hidden,
     * father absorbs the rest as pure asabah.
     */
    public function test_ft019_father_blocks_paternal_grandfather(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FATHER, 1),
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
        ]);

        $blocked = $this->blockedEntryFor($result, HeirType::PATERNAL_GRANDFATHER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::FATHER, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());

        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::one()));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-020: two full brothers raise the mother's sibling-presence count
     * to 1/6 even though those same brothers are separately blocked by the
     * father — the two facts must be computed independently (PRD §12.3).
     */
    public function test_ft020_mother_reduced_by_siblings_later_blocked(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FATHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 2),
            new HeirInput(HeirType::MOTHER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 6)));
        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::of(5, 6)));

        foreach ($result->heirs as $heir) {
            if ($heir->heirType === HeirType::MOTHER) {
                $this->assertContains('FARD-MOTHER-REDUCED-001', $heir->ruleIds);
            }
        }

        $blocked = $this->blockedEntryFor($result, HeirType::FULL_BROTHER);
        $this->assertNotNull($blocked);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-021: a confirmed different-religion impediment disqualifies that
     * entry's whole count with a zero share; the remaining heir(s) of the
     * same type still recalculate normally as if the disqualified one were
     * never in the case (PRD §13.1/§13.2).
     */
    public function test_ft021_confirmed_different_religion_disqualifies_and_remainder_recalculates(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SON, 1, ImpedimentType::DIFFERENT_RELIGION, ImpedimentDetermination::CONFIRMED_BY_AUTHORITY),
            new HeirInput(HeirType::SON, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);

        $blocked = $this->blockedEntryFor($result, HeirType::SON);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirStatus::DISQUALIFIED, $blocked->status);
        $this->assertTrue($blocked->finalShare->isZero());

        $this->assertTrue($this->shareFor($result, HeirType::SON)->equals(Rational::one()));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-022: a disputed impediment (murder) routes the whole calculation
     * to REVIEW_REQUIRED — no final share is issued based on a guess (PRD
     * §9/§13.1). UNKNOWN determination follows the same path.
     */
    public function test_ft022_disputed_impediment_is_review_required(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SON, 1, ImpedimentType::MURDER, ImpedimentDetermination::DISPUTED),
        ]);

        $this->assertSame(CalculationStatus::REVIEW_REQUIRED, $result->status);
        $this->assertSame([], $result->heirs);
    }

    public function test_unknown_impediment_determination_is_also_review_required(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SON, 1, ImpedimentType::APOSTASY, ImpedimentDetermination::UNKNOWN),
        ]);

        $this->assertSame(CalculationStatus::REVIEW_REQUIRED, $result->status);
    }

    public function test_paternal_sister_alone_behaves_like_full_sister_alone(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_SISTER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_SISTER)->equals(Rational::of(1, 2)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(1, 2)));
        $this->assertSame([], Invariants::check($result));
    }

    public function test_both_grandmothers_qualifying_split_equally(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_GRANDMOTHER, 1),
            new HeirInput(HeirType::MATERNAL_GRANDMOTHER, 1),
        ]);

        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDMOTHER)->equals(Rational::of(1, 12)));
        $this->assertTrue($this->shareFor($result, HeirType::MATERNAL_GRANDMOTHER)->equals(Rational::of(1, 12)));
        $this->assertTrue($result->residueShare->equals(Rational::of(5, 6)));
        $this->assertSame([], Invariants::check($result));
    }

    public function test_paternal_grandmother_blocked_by_father_not_only_mother(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FATHER, 1),
            new HeirInput(HeirType::PATERNAL_GRANDMOTHER, 1),
        ]);

        $blocked = $this->blockedEntryFor($result, HeirType::PATERNAL_GRANDMOTHER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::FATHER, $blocked->blockedBy);
        $this->assertSame([], Invariants::check($result));
    }

    public function test_maternal_grandmother_blocked_by_mother(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::MATERNAL_GRANDMOTHER, 1),
        ]);

        $blocked = $this->blockedEntryFor($result, HeirType::MATERNAL_GRANDMOTHER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::MOTHER, $blocked->blockedBy);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-009: grandfather + 1 full brother, no other fard heirs — muqasamah
     * (1/2 each) beats the fixed 1/3 alternative.
     */
    public function test_ft009_grandfather_one_full_brother_muqasamah_wins(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(1, 2)));
        $this->assertSame([], $result->caseFlags);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-010: grandfather + 3 full brothers — the fixed 1/3 beats a 1/4
     * muqasamah share.
     */
    public function test_ft010_grandfather_three_full_brothers_fixed_wins(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 3),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(1, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(2, 3)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-efaraid-comparison.md §3a's paternal-sister
     * mirror (§15.4 sister-weighted pool applies to either sibling tier
     * symmetrically): grandfather alone with a paternal sister, no brother,
     * no other fard heir — grandfather 2/3, sister 1/3 (Asobah Bi al-Ghairi,
     * 2:1 weighting).
     */
    public function test_grandfather_with_a_sister_present_now_computes_for_real(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::PATERNAL_SISTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(2, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_SISTER)->equals(Rational::of(1, 3)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-efaraid-comparison.md §15.3's MAX(1/6, 1/3 of
     * residue, muqasamah of residue) formula, PRD-verbatim from MAIS:
     * daughter's 1/2 fard leaves 1/2 residue; grandfather's MAX picks 1/4
     * (1/3-of-residue and muqasamah both tie at 1/4 here — pool is
     * grandfather+1 brother, muqasamah unit = 1/2 of the 1/2 residue);
     * full brother takes the remaining 1/4 as ordinary asabah.
     */
    public function test_grandfather_with_other_fard_heir_present_now_computes_for_real(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
            new HeirInput(HeirType::DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(1, 4)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(1, 4)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-efaraid-comparison.md §1 — case 32's exact
     * shape, the case that started this build: wife/3 daughters/grandmother
     * already consume the nominal estate before 'Aul, so grandfather falls
     * back to his 1/6 floor and the brother gets nothing (no "1/3 baki"
     * fallback the way grandfather has). 'Aul then scales everything
     * (nominal 27/24) down to exactly 1 (denominator 81 after the 3-way
     * daughter split).
     */
    public function test_grandfather_sibling_case_32_shape_computes_for_real_with_aul(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::WIFE, 1),
            new HeirInput(HeirType::DAUGHTER, 3),
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::MATERNAL_GRANDMOTHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
        ], 50_000_000);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertContains('AUL', $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::WIFE)->equals(Rational::of(9, 81)));
        $this->assertTrue($this->shareFor($result, HeirType::MATERNAL_GRANDMOTHER)->equals(Rational::of(12, 81)));
        // Collective total for all 3 daughters — 16/81 EACH per the
        // research doc's per-person breakdown (48/81 = 16/27 collective).
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(48, 81)));
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(12, 81)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::zero()));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-efaraid-comparison.md §2 — grandfather + brother
     * + mother only (1 sibling present, mother keeps her normal 1/3):
     * residue 2/3, muqasamah (1/3 of the whole estate) beats both 1/6 fixed
     * and 1/3-of-residue (2/9) — opposite branch from case 32, same formula.
     */
    public function test_grandfather_sibling_mother_only_muqasamah_wins(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(1, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(1, 3)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-efaraid-comparison.md §3b — grandfather + full
     * brother + full sister, no other fard heir: pool weight 5 (grandfather
     * 2, brother 2, sister 1) — muqasamah (2/5) beats 1/3, remaining 3/5
     * splits 2:1 between brother and sister.
     */
    public function test_grandfather_full_brother_and_full_sister_muqasamah(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
            new HeirInput(HeirType::FULL_SISTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(2, 5)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(2, 5)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_SISTER)->equals(Rational::of(1, 5)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-efaraid-comparison.md §6a (Q4 follow-up) —
     * Mu'adah (both brother tiers) plus a mother present at the same time:
     * 2 siblings present reduces mother to 1/6 (raw sibling count, before
     * Mu'adah's own final-priority block). Grandfather's MAX ties between
     * 1/3-of-residue and muqasamah (both 5/18); the full brother absorbs
     * the rest, the paternal brother is blocked by the stronger full tier.
     */
    public function test_grandfather_muadah_with_mother_present(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
            new HeirInput(HeirType::PATERNAL_BROTHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertContains('MUADAH', $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 6)));
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(5, 18)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(5, 9)));

        $blocked = $this->blockedEntryFor($result, HeirType::PATERNAL_BROTHER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::FULL_BROTHER, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * The one grandfather+sibling shape with no verified number: Mu'adah
     * (both brother tiers) AND a sister present simultaneously.
     */
    public function test_grandfather_muadah_with_sister_present_stays_review_required(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
            new HeirInput(HeirType::PATERNAL_BROTHER, 1),
            new HeirInput(HeirType::FULL_SISTER, 1),
        ]);

        $this->assertSame(CalculationStatus::REVIEW_REQUIRED, $result->status);
    }

    /**
     * FT-011 / Mu'adah: grandfather + full brother + paternal brother.
     * Paternal brother is "temporarily counted" to shrink the grandfather's
     * muqasamah share, then blocked by the stronger full brother once the
     * residue is actually distributed.
     */
    public function test_ft011_muadah(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
            new HeirInput(HeirType::PATERNAL_BROTHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertContains('MUADAH', $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(1, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(2, 3)));

        $blocked = $this->blockedEntryFor($result, HeirType::PATERNAL_BROTHER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::FULL_BROTHER, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-sibling-tier-conflict.md §1 — full brother takes
     * everything as sole asabah, paternal brother fully excluded (priority
     * exhaustion, not hijab hirman, but still recorded — PRD §28.5).
     */
    public function test_full_brother_excludes_paternal_brother_without_grandfather(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FULL_BROTHER, 1),
            new HeirInput(HeirType::PATERNAL_BROTHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::one()));

        $blocked = $this->blockedEntryFor($result, HeirType::PATERNAL_BROTHER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::FULL_BROTHER, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-sibling-tier-conflict.md §2 — the "1/6
     * complement": one full sister (fard-only, no full brother) leaves 1/6
     * room under the classical 2/3 female-sibling ceiling; paternal sister
     * completes it. No asabah heir exists in this shape, so the remaining
     * 2/6 goes to Baitulmal.
     */
    public function test_full_sister_paternal_sister_complement(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FULL_SISTER, 1),
            new HeirInput(HeirType::PATERNAL_SISTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::FULL_SISTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_SISTER)->equals(Rational::of(1, 6)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(2, 6)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-sibling-tier-conflict.md §3 — 2+ full sisters
     * already exhaust the 2/3 ceiling themselves ("GUGUR" per MAIS's own
     * label) — paternal sister gets zero, recorded BLOCKED (arithmetic
     * exhaustion, not hijab), same framing as sonsDaughterPoolExhausted().
     */
    public function test_two_full_sisters_exhaust_ceiling_paternal_sister_blocked(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FULL_SISTER, 2),
            new HeirInput(HeirType::PATERNAL_SISTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::FULL_SISTER)->equals(Rational::of(2, 3)));

        $blocked = $this->blockedEntryFor($result, HeirType::PATERNAL_SISTER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::FULL_SISTER, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-sibling-tier-conflict.md §4 — no full brother:
     * full sister stays fard-only (1/2), paternal brother is the ordinary
     * next-in-line asabah heir and takes the entire residue, uncapped by
     * any ceiling.
     */
    public function test_full_sister_fard_paternal_brother_takes_residue(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FULL_SISTER, 1),
            new HeirInput(HeirType::PATERNAL_BROTHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::FULL_SISTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_BROTHER)->equals(Rational::of(1, 2)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-sibling-tier-conflict.md §5 — full brother alone
     * takes everything; a paternal sister (either sex's tier) is fully
     * excluded the same way case 1's paternal brother is.
     */
    public function test_full_brother_excludes_paternal_sister(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FULL_BROTHER, 1),
            new HeirInput(HeirType::PATERNAL_SISTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::one()));

        $blocked = $this->blockedEntryFor($result, HeirType::PATERNAL_SISTER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::FULL_BROTHER, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/research/faraid-sibling-tier-conflict.md §6 — a lone full sister
     * promoted to Asabah Ma'al Ghairi by a qualifying daughter takes the
     * entire residue herself; paternal sister is excluded the same way as
     * when full-tier occupies the ordinary asabah role.
     */
    public function test_daughter_full_sister_ma_al_ghairi_excludes_paternal_sister(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 1),
            new HeirInput(HeirType::FULL_SISTER, 1),
            new HeirInput(HeirType::PATERNAL_SISTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_SISTER)->equals(Rational::of(1, 2)));

        $blocked = $this->blockedEntryFor($result, HeirType::PATERNAL_SISTER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::FULL_SISTER, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * Hand-traced (not MAIS-tested) dense 4-way combo flagged in
     * docs/research/faraid-sibling-tier-conflict.md's closing note: full
     * brother + full sister + paternal brother + paternal sister all at
     * once. Derived directly from cases 1+5 above (a full brother present
     * fully occupies the asabah role, excluding BOTH paternal types
     * regardless of what else is in the paternal tier) — full brother+full
     * sister pair 2:1 on the residue, both paternal siblings blocked.
     */
    public function test_dense_four_way_sibling_tier_combination(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FULL_BROTHER, 1),
            new HeirInput(HeirType::FULL_SISTER, 1),
            new HeirInput(HeirType::PATERNAL_BROTHER, 1),
            new HeirInput(HeirType::PATERNAL_SISTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(2, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_SISTER)->equals(Rational::of(1, 3)));

        $blockedBrother = $this->blockedEntryFor($result, HeirType::PATERNAL_BROTHER);
        $this->assertNotNull($blockedBrother);
        $this->assertTrue($blockedBrother->finalShare->isZero());

        $blockedSister = $this->blockedEntryFor($result, HeirType::PATERNAL_SISTER);
        $this->assertNotNull($blockedSister);
        $this->assertTrue($blockedSister->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-008: husband + mother + 2 maternal siblings + 1 full brother — the
     * Musytarikah trigger. Without detecting this pattern first, the full
     * brother would get 0 under plain asabah rules (fard shares already
     * exhaust the estate) instead of the profile's actual 1/9 share.
     */
    public function test_ft008_musytarikah(): void
    {
        $result = $this->calculate(DeceasedGender::FEMALE, [
            new HeirInput(HeirType::HUSBAND, 1),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::MATERNAL_BROTHER, 1),
            new HeirInput(HeirType::MATERNAL_SISTER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertContains('MUSYTARIKAH', $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::HUSBAND)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 6)));
        $this->assertTrue($this->shareFor($result, HeirType::MATERNAL_BROTHER)->equals(Rational::of(1, 9)));
        $this->assertTrue($this->shareFor($result, HeirType::MATERNAL_SISTER)->equals(Rational::of(1, 9)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(1, 9)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * Only 1 maternal sibling (below the >=2 trigger) — Musytarikah must
     * not fire; the full brother instead just takes the normal leftover
     * residue as plain asabah. Mother is still reduced to 1/6 though — her
     * raw sibling-presence count is 2 (1 maternal brother + 1 full
     * brother), independent of Musytarikah's own >=2-maternal-only test.
     */
    public function test_musytarikah_does_not_fire_with_only_one_maternal_sibling(): void
    {
        $result = $this->calculate(DeceasedGender::FEMALE, [
            new HeirInput(HeirType::HUSBAND, 1),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::MATERNAL_BROTHER, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertSame([], $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::HUSBAND)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(1, 6)));
        $this->assertTrue($this->shareFor($result, HeirType::MATERNAL_BROTHER)->equals(Rational::of(1, 6)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_BROTHER)->equals(Rational::of(1, 6)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * FT-012: Akdariyyah's canonical trigger. Production-disabled by
     * default (ADR-049 #8) — detected but returned as REVIEW_REQUIRED, not
     * silently guessed or silently computed for real users.
     */
    public function test_ft012_akdariyyah_disabled_by_default_is_review_required(): void
    {
        $result = $this->calculate(DeceasedGender::FEMALE, [
            new HeirInput(HeirType::HUSBAND, 1),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::FULL_SISTER, 1),
        ]);

        $this->assertSame(CalculationStatus::REVIEW_REQUIRED, $result->status);
        $this->assertContains('AKDARIYYAH', $result->caseFlags);
    }

    /**
     * FT-012's internal golden numbers, only reachable with the flag
     * enabled (never the production Selangor profile — ADR-049 #8).
     */
    public function test_ft012_akdariyyah_internal_computation_behind_flag(): void
    {
        $profile = new RuleProfile(
            key: SelangorMaisSyafiiV1::KEY,
            version: SelangorMaisSyafiiV1::VERSION,
            residuePolicy: new SelangorBaitulmalResiduePolicy,
            akdariyyahEnabled: true,
        );

        $result = FaraidEngine::calculate(
            new CalculationInput(DeceasedGender::FEMALE, [
                new HeirInput(HeirType::HUSBAND, 1),
                new HeirInput(HeirType::MOTHER, 1),
                new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
                new HeirInput(HeirType::FULL_SISTER, 1),
            ]),
            $profile,
        );

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertContains('AKDARIYYAH', $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::HUSBAND)->equals(Rational::of(9, 27)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(6, 27)));
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(8, 27)));
        $this->assertTrue($this->shareFor($result, HeirType::FULL_SISTER)->equals(Rational::of(4, 27)));
        $this->assertSame([], Invariants::check($result));
    }

    public function test_akdariyyah_with_paternal_sister_variant_also_computes_when_enabled(): void
    {
        $profile = new RuleProfile(
            key: SelangorMaisSyafiiV1::KEY,
            version: SelangorMaisSyafiiV1::VERSION,
            residuePolicy: new SelangorBaitulmalResiduePolicy,
            akdariyyahEnabled: true,
        );

        $result = FaraidEngine::calculate(
            new CalculationInput(DeceasedGender::FEMALE, [
                new HeirInput(HeirType::HUSBAND, 1),
                new HeirInput(HeirType::MOTHER, 1),
                new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
                new HeirInput(HeirType::PATERNAL_SISTER, 1),
            ]),
            $profile,
        );

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_SISTER)->equals(Rational::of(4, 27)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * PRD §27 — every CALCULATED result carries an ordered trace, not just
     * per-heir ruleIds. Covers a normal hijab+fard+asabah case (FT-018's
     * composition): INPUT first, HIJAB entry for the blocked heir, FARD/
     * ASABAH entries for the eligible heirs, VALIDATION last.
     */
    public function test_trace_is_populated_for_a_calculated_result(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::WIFE, 1),
            new HeirInput(HeirType::SON, 1),
            new HeirInput(HeirType::FULL_BROTHER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertNotEmpty($result->trace);

        $stages = array_map(fn ($entry) => $entry->stage, $result->trace);
        $this->assertSame('INPUT', $stages[0]);
        $this->assertSame('VALIDATION', $stages[array_key_last($stages)]);
        $this->assertContains('HIJAB', $stages);
        $this->assertContains('FARD', $stages);
        $this->assertContains('ASABAH', $stages);

        // Sequence numbers are strictly ordered, no gaps or repeats.
        $sequences = array_map(fn ($entry) => $entry->sequence, $result->trace);
        $this->assertSame(range(1, count($sequences)), $sequences);
    }

    /**
     * A disqualified (impediment) heir gets an IMPEDIMENT trace stage,
     * distinct from a hijab-blocked heir's HIJAB stage.
     */
    public function test_trace_tags_a_disqualified_heir_as_impediment_not_hijab(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SON, 1, ImpedimentType::DIFFERENT_RELIGION, ImpedimentDetermination::CONFIRMED_BY_AUTHORITY),
            new HeirInput(HeirType::SON, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $stages = array_map(fn ($entry) => $entry->stage, $result->trace);
        $this->assertContains('IMPEDIMENT', $stages);
        $this->assertNotContains('HIJAB', $stages);
    }

    /**
     * A non-CALCULATED result (REVIEW_REQUIRED here) carries no trace —
     * there is nothing to trace when no share was ever assigned.
     */
    public function test_trace_stays_empty_for_a_non_calculated_result(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SON, 1, ImpedimentType::MURDER, ImpedimentDetermination::DISPUTED),
        ]);

        $this->assertSame(CalculationStatus::REVIEW_REQUIRED, $result->status);
        $this->assertSame([], $result->trace);
    }

    // ADR-055 slice 1 — son's son / son's daughter, isolated (no daughter/
    // father/paternal-grandfather/sibling) patterns only. Golden numbers
    // verified against MAIS E-FARAID + Mufti WP Irsyad Fatwa 754,
    // docs/research/faraid-sons-daughter-verification.md. Own GT- prefix,
    // deliberately not FT- — these aren't part of PRD §33's own 25-test
    // canonical suite.

    /**
     * GT-SONSDAUGHTER-001 (research scenario 1, Tier A): a single son's
     * daughter alone gets the same 1/2 a daughter would, one generation
     * down; Selangor Baitulmal takes the rest (no son's son to be asabah).
     */
    public function test_gt_sonsdaughter_001_single_alone(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(1, 2)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-002 (research scenario 2, Tier A): 2+ son's daughters
     * collectively get 2/3, same as multiple daughters would.
     */
    public function test_gt_sonsdaughter_002_multiple_alone(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SONS_DAUGHTER, 3),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(2, 3)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(1, 3)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-003 (research scenario 5, Tier A): son's son + son's
     * daughter together are ASABAH_BI_AL_GHAIRI, 2:1, same mechanic as
     * SON+DAUGHTER one generation down.
     */
    public function test_gt_sonsdaughter_003_asabah_pair(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SONS_SON, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::SONS_SON)->equals(Rational::of(2, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(1, 3)));
        $this->assertNull($result->residueRecipient);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-004 (research scenario 6, Tier A): son's son alone
     * takes everything as ASABAH_BI_AL_NAFSI, same as SON alone would.
     */
    public function test_gt_sonsdaughter_004_sons_son_alone(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SONS_SON, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::SONS_SON)->equals(Rational::one()));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-005 (research scenario 7, Tier A): a son fully blocks
     * his own children — never hidden, recorded BLOCKED (PRD's "never hide
     * blocked heirs" rule).
     */
    public function test_gt_sonsdaughter_005_blocked_by_son(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::SON, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::SON)->equals(Rational::one()));

        $blocked = $this->blockedEntryFor($result, HeirType::SONS_DAUGHTER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::SON, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * A son's daughter counts as a "qualifying descendant" for spouse/
     * mother share-reduction purposes, same as any other descendant type —
     * Facts/FactsBuilder already carried sonsDaughterCount before ADR-055,
     * this just confirms the wiring end-to-end through a real calculation.
     */
    public function test_sons_daughter_triggers_spouse_reduced_share(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::WIFE, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::WIFE)->equals(Rational::of(1, 8)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(3, 8)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * Son's-daughter fard shares feed into 'Aul like any other fard share —
     * generic Rational summation, no special-casing needed (PRD §14).
     */
    public function test_sons_daughters_participate_in_aul(): void
    {
        $result = $this->calculate(DeceasedGender::FEMALE, [
            new HeirInput(HeirType::HUSBAND, 1),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 2),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertContains('AUL', $result->caseFlags);
        // Base 12: husband 1/4=3/12, mother 1/6=2/12, son's-daughters 2/3=8/12 -> 13/12, normalize /13.
        $this->assertTrue($this->shareFor($result, HeirType::HUSBAND)->equals(Rational::of(3, 13)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(2, 13)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(8, 13)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-006 (research scenario 3, Tier A): exactly one daughter
     * + son's daughter(s) — daughter 1/2, son's daughter pool the 1/6
     * complement. Selangor Baitulmal takes the rest.
     */
    public function test_gt_sonsdaughter_006_daughter_complement(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(1, 6)));
        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(1, 3)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-007 (research scenario 3 variant, Tier A): the 1/6
     * complement is a fixed POOL regardless of how many son's daughters
     * qualify — 3 of them still collectively take 1/6 (the row carries the
     * collective share; per-person would be 1/18).
     */
    public function test_gt_sonsdaughter_007_complement_pool_ignores_count(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 3),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(1, 6)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-008 (research scenario 4, Tier A): 2+ daughters consume
     * the whole 2/3 ceiling — son's daughter gets zero. Recorded as BLOCKED
     * (never hide blocked heirs) with blockedBy DAUGHTER, but the mechanism
     * is arithmetic exhaustion, NOT a hijab rule (research §8).
     */
    public function test_gt_sonsdaughter_008_pool_exhausted_by_daughters(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 2),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(2, 3)));

        $blocked = $this->blockedEntryFor($result, HeirType::SONS_DAUGHTER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirStatus::BLOCKED, $blocked->status);
        $this->assertSame(HeirType::DAUGHTER, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());

        $this->assertSame('BAITULMAL', $result->residueRecipient);
        $this->assertTrue($result->residueShare->equals(Rational::of(1, 3)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-009 (research scenario 5 compound, Tier B — founder
     * sign-off, ADR-059): 2+ daughters take 2/3 fixed, the remaining 1/3
     * residue is split asabah bi al-ghairi 2:1 between son's son and son's
     * daughter — 2/9 + 1/9. Mechanic follows directly from scenario 5's
     * asabah-bi-al-ghairi + ordinary fixed-then-residue sequencing.
     */
    public function test_gt_sonsdaughter_009_compound_two_daughters_asabah_residue(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 2),
            new HeirInput(HeirType::SONS_SON, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(2, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_SON)->equals(Rational::of(2, 9)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(1, 9)));
        $this->assertNull($result->residueRecipient);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-010 (research scenario 5 compound with one daughter):
     * daughter 1/2 fixed, son's son + son's daughter split the 1/2 residue
     * 2:1 — 1/3 + 1/6.
     */
    public function test_gt_sonsdaughter_010_compound_one_daughter_asabah_residue(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::DAUGHTER, 1),
            new HeirInput(HeirType::SONS_SON, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_SON)->equals(Rational::of(1, 3)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(1, 6)));
        $this->assertNull($result->residueRecipient);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-011: the 1/6 complement feeds into 'Aul like any other
     * fard share — husband 1/4 + mother 1/6 + daughter 1/2 + son's daughter
     * 1/6 = 13/12, normalized /13. Engine mechanics, not new law (ADR-059).
     */
    public function test_gt_sonsdaughter_011_complement_participates_in_aul(): void
    {
        $result = $this->calculate(DeceasedGender::FEMALE, [
            new HeirInput(HeirType::HUSBAND, 1),
            new HeirInput(HeirType::MOTHER, 1),
            new HeirInput(HeirType::DAUGHTER, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertContains('AUL', $result->caseFlags);
        $this->assertTrue($this->shareFor($result, HeirType::HUSBAND)->equals(Rational::of(3, 13)));
        $this->assertTrue($this->shareFor($result, HeirType::MOTHER)->equals(Rational::of(2, 13)));
        $this->assertTrue($this->shareFor($result, HeirType::DAUGHTER)->equals(Rational::of(6, 13)));
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(2, 13)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * GT-SONSDAUGHTER-012, revised: docs/research/faraid-efaraid-
     * comparison.md §4a — grandfather + a lone son's daughter now computes
     * for real (the old blanket cucu-scope guard is gone). No new
     * interaction logic needed — it's the exact same ascendant-male formula
     * already used for grandfather+real-daughter: cucu perempuan 1/2 fard,
     * grandfather 1/6 fixed + 1/3 residue as asabah = 1/2 total.
     */
    public function test_gt_sonsdaughter_012_grandfather_cucu_now_computes_for_real(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::PATERNAL_GRANDFATHER, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::PATERNAL_GRANDFATHER)->equals(Rational::of(1, 2)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * Hand-traced (not MAIS-tested — the MAIS pass this session tested
     * father+cucu only combined WITH a grandfather-analogous shape, not
     * father alone; this sub-case is derived, not live-verified, per the
     * cucu-scope-conflict closure): father + a lone son's daughter, no
     * other heir. FardResolver::resolveAscendantMale()'s FATHER branch is
     * the exact same code path as the grandfather one, female-descendant-
     * only → 1/6 fixed + residue as asabah, same shape as father+real-
     * daughter (already-supported combo since ADR-059).
     */
    public function test_sons_daughter_with_father_now_computes_for_real(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FATHER, 1),
            new HeirInput(HeirType::SONS_DAUGHTER, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::SONS_DAUGHTER)->equals(Rational::of(1, 2)));
        $this->assertTrue($this->shareFor($result, HeirType::FATHER)->equals(Rational::of(1, 2)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * Hand-traced (not MAIS-tested — mirrors docs/research/faraid-efaraid-
     * comparison.md §4b/§6c's confirmed mechanism minus the grandfather):
     * a son's son fully hijab-blocks a full brother (HijabResolver, same
     * rule as a real son) before any asabah competition, then takes the
     * entire residue himself as sole asabah — no ascendant present here at
     * all, so nothing else to compute.
     */
    public function test_sons_son_with_full_brother_now_computes_for_real(): void
    {
        $result = $this->calculate(DeceasedGender::MALE, [
            new HeirInput(HeirType::FULL_BROTHER, 1),
            new HeirInput(HeirType::SONS_SON, 1),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->shareFor($result, HeirType::SONS_SON)->equals(Rational::one()));

        $blocked = $this->blockedEntryFor($result, HeirType::FULL_BROTHER);
        $this->assertNotNull($blocked);
        $this->assertSame(HeirType::SONS_SON, $blocked->blockedBy);
        $this->assertTrue($blocked->finalShare->isZero());
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * docs/adr.md ADR-060 — named-mode engine behaviour.
     */
    private function calculateNamed(DeceasedGender $gender, array $namedHeirs, ?int $netEstateSen = null): CalculationResult
    {
        return FaraidEngine::calculate(
            new CalculationInput($gender, [], $netEstateSen, $namedHeirs),
            SelangorMaisSyafiiV1::make(),
        );
    }

    private function namedResultFor(CalculationResult $result, string $name): mixed
    {
        foreach ($result->heirs as $heir) {
            if ($heir->name === $name) {
                return $heir;
            }
        }

        return null;
    }

    /**
     * ADR-060 #7 — named persons compute through the SAME engine as their
     * aggregate equivalents. Two named sons + one named daughter must equal
     * the FT-001 golden numbers exactly (wife 1/8, son 7/12, daughter 7/24).
     */
    public function test_named_ft001_equivalent_matches_golden_numbers(): void
    {
        $result = $this->calculateNamed(DeceasedGender::MALE, [
            new NamedHeirInput(HeirType::WIFE, 'Siti'),
            new NamedHeirInput(HeirType::SON, 'Ahmad'),
            new NamedHeirInput(HeirType::DAUGHTER, 'Fatimah'),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->namedResultFor($result, 'Siti')->finalShare->equals(Rational::of(1, 8)));
        $this->assertTrue($this->namedResultFor($result, 'Ahmad')->finalShare->equals(Rational::of(7, 12)));
        $this->assertTrue($this->namedResultFor($result, 'Fatimah')->finalShare->equals(Rational::of(7, 24)));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * ADR-060 #11 — per-individual results: two named sons of the same type
     * split the class share equally (2 sons asabah → each gets half of the
     * sons' combined share), each carrying their own name.
     */
    public function test_named_persons_split_class_share_per_individual(): void
    {
        $result = $this->calculateNamed(DeceasedGender::MALE, [
            new NamedHeirInput(HeirType::SON, 'Ahmad'),
            new NamedHeirInput(HeirType::SON, 'Bakar'),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);
        $this->assertTrue($this->namedResultFor($result, 'Ahmad')->finalShare->equals(Rational::of(1, 2)));
        $this->assertTrue($this->namedResultFor($result, 'Bakar')->finalShare->equals(Rational::of(1, 2)));
        $this->assertCount(2, $result->heirs);
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * ADR-060 #8 — a named person with religion NON_MUSLIM is disqualified
     * via the SAME DIFFERENT_RELIGION rule as an entry-level confirmed
     * impediment (FT-021 equivalence), with the remaining heir recalculating
     * as if that person never existed.
     */
    public function test_named_non_muslim_disqualifies_and_remainder_recalculates(): void
    {
        $result = $this->calculateNamed(DeceasedGender::MALE, [
            new NamedHeirInput(HeirType::SON, 'Ahmad', religionStatus: ReligionStatus::NON_MUSLIM),
            new NamedHeirInput(HeirType::SON, 'Bakar'),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);

        $disqualified = $this->blockedEntryFor($result, HeirType::SON);
        $this->assertNotNull($disqualified);
        $this->assertSame(HeirStatus::DISQUALIFIED, $disqualified->status);
        $this->assertSame('Ahmad', $disqualified->name);
        $this->assertContains('IMPEDIMENT-DIFFERENT_RELIGION-DISQUALIFIED-001', $disqualified->ruleIds);

        $this->assertTrue($this->namedResultFor($result, 'Bakar')->finalShare->equals(Rational::one()));
        $this->assertSame([], Invariants::check($result));
    }

    /**
     * ADR-060 #4 — a named person with DISPUTED religion routes the WHOLE
     * case to REVIEW_REQUIRED (no final share based on a guess), mirroring
     * FT-022's whole-case posture for entry-level impediments.
     */
    public function test_named_disputed_religion_is_whole_case_review_required(): void
    {
        $result = $this->calculateNamed(DeceasedGender::MALE, [
            new NamedHeirInput(HeirType::SON, 'Ahmad', religionStatus: ReligionStatus::DISPUTED),
            new NamedHeirInput(HeirType::SON, 'Bakar'),
        ]);

        $this->assertSame(CalculationStatus::REVIEW_REQUIRED, $result->status);
        $this->assertSame([], $result->heirs);
    }

    /**
     * ADR-060 #4 — UNKNOWN lineage is a high-impact unresolved fact → whole
     * case REVIEW_REQUIRED (the disputed-paternity case PRD §4.3 says the
     * calculator must not adjudicate automatically).
     */
    public function test_named_unknown_lineage_is_review_required(): void
    {
        $result = $this->calculateNamed(DeceasedGender::MALE, [
            new NamedHeirInput(HeirType::SON, 'Ahmad', lineageStatus: LineageStatus::UNKNOWN),
        ]);

        $this->assertSame(CalculationStatus::REVIEW_REQUIRED, $result->status);
    }

    /**
     * ADR-060 #4 — a named person with alive_at_death UNKNOWN is also an
     * unresolved high-impact fact → REVIEW_REQUIRED.
     */
    public function test_named_unknown_alive_at_death_is_review_required(): void
    {
        $result = $this->calculateNamed(DeceasedGender::MALE, [
            new NamedHeirInput(HeirType::SON, 'Ahmad', aliveAtDeath: AliveAtDeathStatus::UNKNOWN),
        ]);

        $this->assertSame(CalculationStatus::REVIEW_REQUIRED, $result->status);
    }

    /**
     * ADR-060 #9 — alive_at_death=NO is an INPUT_ERROR (the §32.1 invariant
     * "person marked dead before deceased cannot be counted"), not a silent
     * exclusion.
     */
    public function test_named_dead_person_is_input_error(): void
    {
        $result = $this->calculateNamed(DeceasedGender::MALE, [
            new NamedHeirInput(HeirType::SON, 'Ahmad', aliveAtDeath: AliveAtDeathStatus::NO),
        ]);

        $this->assertSame(CalculationStatus::INPUT_ERROR, $result->status);
        $this->assertContains('NAMED_HEIR_DEAD_BEFORE_DECEASED', $result->warnings);
    }

    /**
     * ADR-060 #12 — same name + same type twice is an INPUT_ERROR, not a
     * silent double-count.
     */
    public function test_named_duplicate_person_is_input_error(): void
    {
        $result = $this->calculateNamed(DeceasedGender::MALE, [
            new NamedHeirInput(HeirType::SON, 'Ahmad'),
            new NamedHeirInput(HeirType::SON, 'Ahmad'),
        ]);

        $this->assertSame(CalculationStatus::INPUT_ERROR, $result->status);
        $this->assertContains('NAMED_HEIR_DUPLICATE', $result->warnings);
    }

    /**
     * ADR-060 #7/#11 — a named wife with a confirmed impediment is
     * disqualified, and the surviving wife of the same collective class gets
     * the FULL 1/4 (no qualifying descendant → the standard wife fard; the
     * class share is not halved — the disqualified wife is excluded from
     * heirCounts by construction).
     */
    public function test_named_confirmed_impediment_disqualifies_individual_not_class(): void
    {
        $result = $this->calculateNamed(DeceasedGender::MALE, [
            new NamedHeirInput(
                HeirType::WIFE,
                'Aminah',
                impedimentType: ImpedimentType::DIFFERENT_RELIGION,
                impedimentDetermination: ImpedimentDetermination::CONFIRMED_BY_AUTHORITY,
            ),
            new NamedHeirInput(HeirType::WIFE, 'Salmah'),
        ]);

        $this->assertSame(CalculationStatus::CALCULATED, $result->status);

        $disqualified = $this->blockedEntryFor($result, HeirType::WIFE);
        $this->assertNotNull($disqualified);
        $this->assertSame('Aminah', $disqualified->name);
        $this->assertTrue($this->namedResultFor($result, 'Salmah')->finalShare->equals(Rational::of(1, 4)));
        $this->assertSame([], Invariants::check($result));
    }
}
