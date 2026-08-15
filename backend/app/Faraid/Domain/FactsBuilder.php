<?php

namespace App\Faraid\Domain;

final class FactsBuilder
{
    public static function build(CalculationInput $input): Facts
    {
        return new Facts(
            hasHusband: $input->countOf(HeirType::HUSBAND) > 0,
            wifeCount: $input->countOf(HeirType::WIFE),
            hasFather: $input->countOf(HeirType::FATHER) > 0,
            hasMother: $input->countOf(HeirType::MOTHER) > 0,
            sonCount: $input->countOf(HeirType::SON),
            daughterCount: $input->countOf(HeirType::DAUGHTER),
            sonsSonCount: $input->countOf(HeirType::SONS_SON),
            sonsDaughterCount: $input->countOf(HeirType::SONS_DAUGHTER),
            hasPaternalGrandfather: $input->countOf(HeirType::PATERNAL_GRANDFATHER) > 0,
            hasPaternalGrandmother: $input->countOf(HeirType::PATERNAL_GRANDMOTHER) > 0,
            hasMaternalGrandmother: $input->countOf(HeirType::MATERNAL_GRANDMOTHER) > 0,
            fullBrotherCount: $input->countOf(HeirType::FULL_BROTHER),
            paternalBrotherCount: $input->countOf(HeirType::PATERNAL_BROTHER),
            maternalBrotherCount: $input->countOf(HeirType::MATERNAL_BROTHER),
            fullSisterCount: $input->countOf(HeirType::FULL_SISTER),
            paternalSisterCount: $input->countOf(HeirType::PATERNAL_SISTER),
            maternalSisterCount: $input->countOf(HeirType::MATERNAL_SISTER),
        );
    }
}
