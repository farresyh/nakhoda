<?php

namespace App\Faraid\Domain;

enum ShareMethod: string
{
    case FARD = 'FARD';
    case ASABAH_BI_AL_NAFSI = 'ASABAH_BI_AL_NAFSI';
    case ASABAH_BI_AL_GHAIRI = 'ASABAH_BI_AL_GHAIRI';
    case ASABAH_MA_AL_GHAIRI = 'ASABAH_MA_AL_GHAIRI';
    case FARD_PLUS_ASABAH = 'FARD_PLUS_ASABAH';
    case SPECIAL = 'SPECIAL';
    case BAITULMAL = 'BAITULMAL';
}
