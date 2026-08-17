<?php

namespace App\Faraid\Domain\Rules;

/**
 * docs/adr.md ADR-057 — rule explanation register ("Mengapa bahagian ini?").
 * Platform-level deterministic content, co-located with the rule definitions
 * it explains, zero DB. One entry per rule ID the engine can emit:
 *
 * - the 47 PHP constants across FardResolver/HijabResolver/AsabahResolver/
 *   SelangorBaitulmalResiduePolicy (see RuleExplanationsTest's coverage
 *   assertion — it reflects the resolvers so this map can't drift from them);
 * - the 11 SPECIAL-* literals emitted by FaraidEngine;
 * - the 4 dynamic IMPEDIMENT-{TYPE}-DISQUALIFIED-001 IDs.
 *
 * `name` is a short Malay label, `explanation` a one/two-line BM "why"
 * (P-03's "Reason:" style), `source_ids` point at the SRC-* governance
 * register served by GET /api/faraid/profiles/:key (ADR-054 #5, PRD §38) —
 * links, not inlined authority text, so one source of truth is kept.
 *
 * PRD §4.1's "explanations" V1 item, superseding ADR-049 #10's "raw rule-ID
 * trail suffices" reading for this one concern only (ADR-057 #9). BM only.
 */
final class RuleExplanations
{
    /**
     * @var array<string, array{name: string, explanation: string, source_ids: list<string>}>
     */
    public const ALL = [
        // ------------------------------------------------------------- Fard
        FardResolver::RULE_HUSBAND_NORMAL => [
            'name' => 'Suami — 1/2',
            'explanation' => 'Suami mendapat 1/2 apabila tiada anak atau keturunan lelaki (anak lelaki/cucu lelaki) yang boleh menurunkan bahagiannya. Ini bahagian fardu asas suami (PRD §12.1).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_HUSBAND_CHILD => [
            'name' => 'Suami — 1/4',
            'explanation' => 'Suami mendapat 1/4 apabila ada anak atau keturunan lelaki (anak lelaki/cucu lelaki) — kehadiran waris keturunan mengurangkan bahagian suami dari 1/2 kepada 1/4 (PRD §12.1).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_WIFE_NORMAL => [
            'name' => 'Isteri — 1/4',
            'explanation' => 'Isteri-isteri (secara kolektif) mendapat 1/4 apabila tiada anak atau keturunan lelaki. Jika lebih seorang isteri, bahagian kolektif dibahagi sama rata antara mereka (PRD §12.2).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_WIFE_CHILD => [
            'name' => 'Isteri — 1/8',
            'explanation' => 'Isteri-isteri (secara kolektif) mendapat 1/8 apabila ada anak atau keturunan lelaki — kehadiran waris keturunan mengurangkan bahagian isteri dari 1/4 kepada 1/8. Jika lebih seorang, bahagian kolektif dibahagi sama rata (PRD §12.2).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_MOTHER_NORMAL => [
            'name' => 'Ibu — 1/3',
            'explanation' => 'Ibu mendapat 1/3 apabila tiada anak/keturunan dan tiada dua atau lebih adik-beradik si mati yang hadir — keadaan biasa yang tidak mengurangkan bahagian ibu (PRD §12.3).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_MOTHER_REDUCED => [
            'name' => 'Ibu — 1/6',
            'explanation' => 'Ibu mendapat 1/6 apabila ada anak/keturunan ATAU sekurang-kurangnya dua adik-beradik si mati hadir. Kiraan ini melihat kehadiran adik-beradik sebelum hijab dikenakan pada mereka (PRD §12.3 — sibling-presence ditentukan sebelum final eligibility).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_FATHER_ASABAH => [
            'name' => 'Bapa — asabah (baki)',
            'explanation' => 'Bapa mengambil seluruh baki harta selepas bahagian fardu waris lain apabila tiada anak/keturunan — dia waris asabah peringkat tertinggi dalam keadaan ini (PRD §12.4).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_FATHER_MALE_DESCENDANT => [
            'name' => 'Bapa — 1/6 (ada anak lelaki)',
            'explanation' => 'Bapa mendapat 1/6 tetap apabila ada anak lelaki (keturunan lelaki yang lebih dekat) — anak lelaki mengambil baki sebagai asabah, bapa hanya bahagian fardu 1/6 (PRD §12.4).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_FATHER_FEMALE_DESCENDANT => [
            'name' => 'Bapa — 1/6 + baki (anak perempuan sahaja)',
            'explanation' => 'Apabila hanya ada anak perempuan (tiada anak lelaki), bapa mendapat 1/6 fardu TAMBAH baki harta sebagai asabah — tiada agnat lelaki lebih dekat bersaing untuk baki (PRD §12.4).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_GRANDFATHER_ASABAH => [
            'name' => 'Datuk — asabah (baki)',
            'explanation' => 'Datuk (bapa kepada bapa) mengambil seluruh baki harta sebagai asabah apabila tiada bapa dan tiada anak/keturunan. Keadaan ini hanya terpakai bila datuk tidak terdinding oleh bapa (PRD §12.8).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_GRANDFATHER_MALE_DESCENDANT => [
            'name' => 'Datuk — 1/6 (ada anak lelaki)',
            'explanation' => 'Datuk mendapat 1/6 tetap apabila ada anak lelaki (keturunan lelaki lebih dekat) — sama corak dengan bapa, anak lelaki mengambil baki sebagai asabah (PRD §12.8).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_GRANDFATHER_FEMALE_DESCENDANT => [
            'name' => 'Datuk — 1/6 + baki (anak perempuan sahaja)',
            'explanation' => 'Apabila hanya ada anak perempuan (tiada anak lelaki), datuk mendapat 1/6 fardu TAMBAH baki sebagai asabah — tiada agnat lelaki lebih dekat bersaing untuk baki (PRD §12.8).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_GRANDMOTHER_ALONE => [
            'name' => 'Nenek — 1/6',
            'explanation' => 'Nenek (seorang, sama ada ibu kepada bapa atau ibu kepada ibu) mendapat 1/6 apabila tiada ibu (yang mendindingkannya) dan tiada nenek lain yang berkongsi — satu nenek berkelayakan sahaja (PRD §12.9).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_GRANDMOTHER_SHARED => [
            'name' => 'Nenek-nenek — 1/12 setiap seorang',
            'explanation' => 'Apabila kedua-dua nenek berkelayakan (ibu kepada bapa dan ibu kepada ibu) hadir tanpa ibu, kolektif 1/6 dibahagi sama — setiap nenek mendapat 1/12 (PRD §12.9).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_DAUGHTER_SINGLE => [
            'name' => 'Anak perempuan — 1/2 (seorang)',
            'explanation' => 'Anak perempuan tunggal mendapat 1/2 apabila tiada anak lelaki (dengan anak lelaki dia jadi asabah bi al-ghairi bersama anak lelaki, bukan fardu) (PRD §12.5).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_DAUGHTER_MULTIPLE => [
            'name' => 'Anak perempuan — 2/3 (dua atau lebih)',
            'explanation' => 'Dua atau lebih anak perempuan (tanpa anak lelaki) mendapat 2/3 secara kolektif, dibahagi sama rata antara mereka (PRD §12.5).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_SONS_DAUGHTER_SINGLE => [
            'name' => 'Cucu perempuan — 1/2 (seorang)',
            'explanation' => 'Cucu perempuan (anak perempuan kepada anak lelaki) tunggal yang berkelayakan mendapat 1/2 apabila tiada waris lebih dekat yang menukar/terdinding bahagiannya — pola terpencil sahaja dalam engine versi ini (PRD §12.7, ADR-055 slice 1).',
            'source_ids' => ['SRC-MAIS-KFARAID', 'SRC-MUFTIWP-ASABAH'],
        ],
        FardResolver::RULE_SONS_DAUGHTER_MULTIPLE => [
            'name' => 'Cucu perempuan — 2/3 (dua atau lebih)',
            'explanation' => 'Dua atau lebih cucu perempuan (anak perempuan kepada anak lelaki) yang berkelayakan mendapat 2/3 secara kolektif apabila tiada waris lebih dekat yang menukar bahagian — pola terpencil sahaja (PRD §12.7, ADR-055 slice 1).',
            'source_ids' => ['SRC-MAIS-KFARAID', 'SRC-MUFTIWP-ASABAH'],
        ],
        FardResolver::RULE_SONS_DAUGHTER_COMPLEMENT => [
            'name' => 'Cucu perempuan — 1/6 (pelengkap kepada anak perempuan)',
            'explanation' => 'Apabila ada satu anak perempuan (dan tiada anak lelaki/cucu lelaki), cucu perempuan mendapat 1/6 secara kolektif — bahagian pelengkap yang melengkapkan kumpulan waris perempuan kepada siling 2/3 al-Quran. Bahagian sama dikongsi tak kira bilangan cucu perempuan (PRD §12.7 research scenario 3, ADR-059).',
            'source_ids' => ['SRC-MAIS-KFARAID', 'SRC-MUFTIWP-ASABAH'],
        ],
        FardResolver::RULE_SONS_DAUGHTER_EXHAUSTED => [
            'name' => 'Cucu perempuan — 0 (siling 2/3 sudah penuh)',
            'explanation' => 'Apabila dua atau lebih anak perempuan (tiada anak lelaki/cucu lelaki), mereka sudah menghabiskan siling 2/3 untuk waris perempuan — cucu perempuan tiada bahagian berbaki. Ini exhaustion aritmetik (pendindingan kurang ke floor), bukan hijab total (PRD §12.7 research scenario 4, ADR-059).',
            'source_ids' => ['SRC-MAIS-KFARAID', 'SRC-MAIS-WARIS-FARDU'],
        ],
        FardResolver::RULE_MATERNAL_SIBLING_SINGLE => [
            'name' => 'Adik-beradik seibu — 1/6 (seorang)',
            'explanation' => 'Seorang adik-beradik seibu mendapat 1/6 apabila tiada bapa/datuk/anak/keturunan yang mendindingkannya. Lelaki dan perempuan dalam golongan ini berkongsi sama rata (bukan 2:1) (PRD §12.10).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_MATERNAL_SIBLING_MULTIPLE => [
            'name' => 'Adik-beradik seibu — 1/3 (dua atau lebih)',
            'explanation' => 'Dua atau lebih adik-beradik seibu mendapat 1/3 secara kolektif, dibahagi sama rata per orang tanpa beza jantina — bukan nisbah 2:1 seperti asabah biasa (PRD §12.10).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_FULL_SISTER_SINGLE => [
            'name' => 'Saudara perempuan seibu sebapa — 1/2',
            'explanation' => 'Saudara perempuan seibu sebapa tunggal mendapat 1/2 apabila tiada saudara lelaki seibu sebapa, tiada anak lelaki/bapa (yang mendindingkan), dan tiada anak perempuan yang menjadikannya asabah ma al-ghairi (PRD §12.11).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_FULL_SISTER_MULTIPLE => [
            'name' => 'Saudara perempuan seibu sebapa — 2/3 (dua atau lebih)',
            'explanation' => 'Dua atau lebih saudara perempuan seibu sebapa mendapat 2/3 secara kolektif dalam keadaan berkelayakan yang sama seperti kes tunggal (PRD §12.11).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_PATERNAL_SISTER_SINGLE => [
            'name' => 'Saudara perempuan sebapa — 1/2',
            'explanation' => 'Saudara perempuan sebapa tunggal mendapat 1/2 dalam keadaan berkelayakan — subordinat kepada saudara seibu sebapa dan waris lebih dekat yang mendindingkan (PRD §12.12).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_PATERNAL_SISTER_MULTIPLE => [
            'name' => 'Saudara perempuan sebapa — 2/3 (dua atau lebih)',
            'explanation' => 'Dua atau lebih saudara perempuan sebapa mendapat 2/3 secara kolektif dalam keadaan berkelayakan yang sama seperti kes tunggal (PRD §12.12).',
            'source_ids' => ['SRC-MAIS-WARIS-FARDU', 'SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_PATERNAL_SISTER_COMPLEMENT => [
            'name' => 'Saudara perempuan sebapa — 1/6 (pelengkap kepada saudara perempuan seibu sebapa)',
            'explanation' => 'Apabila hanya satu saudara perempuan seibu sebapa hadir (tiada saudara lelaki seibu sebapa/sebapa), saudara perempuan sebapa mendapat 1/6 secara kolektif — bahagian pelengkap yang melengkapkan kumpulan saudara perempuan kepada siling 2/3 al-Quran, sama mekanik dengan cucu perempuan/anak perempuan (PRD §12.12).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        FardResolver::RULE_PATERNAL_SISTER_EXHAUSTED => [
            'name' => 'Saudara perempuan sebapa — 0 (siling 2/3 sudah penuh)',
            'explanation' => 'Apabila dua atau lebih saudara perempuan seibu sebapa hadir (tiada saudara lelaki di mana-mana golongan), mereka sudah menghabiskan siling 2/3 sendiri — saudara perempuan sebapa tiada bahagian berbaki. Exhaustion aritmetik, bukan hijab (PRD §12.12).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],

        // ------------------------------------------------------------ Hijab
        HijabResolver::RULE_GRANDFATHER_BLOCKED_BY_FATHER => [
            'name' => 'Datuk terdinding oleh bapa',
            'explanation' => 'Datuk (bapa kepada bapa) tidak mendapat apa-apa apabila bapa si mati masih hidup — bapa ialah waris lelaki yang lebih dekat pada garis keturunan yang sama dan mendindingkan datuk sepenuhnya (hijab hirman) (PRD §12.8).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        HijabResolver::RULE_GRANDMOTHER_BLOCKED_BY_MOTHER => [
            'name' => 'Nenek terdinding oleh ibu',
            'explanation' => 'Nenek (ibu kepada ibu, atau ibu kepada bapa) tidak mendapat apa-apa apabila ibu si mati masih hidup — ibu ialah waris perempuan yang lebih dekat dan mendindingkan nenek sepenuhnya (PRD §12.9).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        HijabResolver::RULE_PATERNAL_GRANDMOTHER_BLOCKED_BY_FATHER => [
            'name' => 'Nenek (ibu kepada bapa) terdinding oleh bapa',
            'explanation' => 'Nenek sebelah bapa (ibu kepada bapa) tidak mendapat apa-apa apabila bapa si mati masih hidup — di bawah profil Selangor, bapa mendindingkan nenek sebelah bapanya sendiri (PRD §12.9).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        HijabResolver::RULE_SIBLING_BLOCKED_BY_FATHER => [
            'name' => 'Adik-beradik terdinding oleh bapa',
            'explanation' => 'Adik-beradik (seibu sebapa atau sebapa) tidak mendapat apa-apa apabila bapa si mati masih hidup — bapa ialah waris lelaki yang lebih dekat dan mendindingkan adik-beradik sepenuhnya (PRD §8.3/§11.3).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        HijabResolver::RULE_SIBLING_BLOCKED_BY_SON => [
            'name' => 'Adik-beradik terdinding oleh anak lelaki',
            'explanation' => 'Adik-beradik tidak mendapat apa-apa apabila ada anak lelaki si mati — anak lelaki ialah waris lelaki yang lebih dekat pada cabang keturunan menurun dan mendindingkan adik-beradik sepenuhnya (PRD §11.3).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        HijabResolver::RULE_SIBLING_BLOCKED_BY_SONS_SON => [
            'name' => 'Adik-beradik terdinding oleh cucu lelaki',
            'explanation' => 'Adik-beradik tidak mendapat apa-apa apabila ada cucu lelaki (anak lelaki kepada anak lelaki) si mati, walaupun tiada anak lelaki sendiri — cucu lelaki tetap waris lelaki keturunan yang mendindingkan adik-beradik sepenuhnya, sama seperti anak lelaki (PRD §11.3/§12.7).',
            'source_ids' => ['SRC-MAIS-KFARAID', 'SRC-MUFTIWP-ASABAH'],
        ],
        HijabResolver::RULE_MATERNAL_SIBLING_BLOCKED => [
            'name' => 'Adik-beradik seibu terdinding',
            'explanation' => 'Adik-beradik seibu tidak mendapat apa-apa apabila ada bapa, datuk, anak lelaki, atau anak perempuan si mati — mana-mana satu waris itu mendindingkan golongan seibu sepenuhnya (PRD §12.10).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        HijabResolver::RULE_SONS_CHILD_BLOCKED_BY_SON => [
            'name' => 'Cucu terdinding oleh anak lelaki',
            'explanation' => 'Cucu (anak lelaki kepada anak lelaki, atau anak perempuan kepada anak lelaki) tidak mendapat apa-apa apabila anak lelaki si mati sendiri masih hidup — waris lelaki lebih dekat pada cabang yang sama mendindingkan anak-anaknya (PRD §12.7, ADR-055 slice 1).',
            'source_ids' => ['SRC-MAIS-KFARAID', 'SRC-MUFTIWP-ASABAH'],
        ],

        // ----------------------------------------------------------- Asabah
        AsabahResolver::RULE_SON_ALONE => [
            'name' => 'Anak lelaki — asabah (baki)',
            'explanation' => 'Anak lelaki (bersendirian, tanpa anak perempuan) mengambil seluruh baki harta selepas semua bahagian fardu — asabah bi al-nafsi (PRD §12.6).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],
        AsabahResolver::RULE_SON_DAUGHTER => [
            'name' => 'Anak lelaki + anak perempuan — 2:1',
            'explanation' => 'Apabila anak lelaki dan anak perempuan hadir bersama, mereka berkongsi baki harta dengan nisbah 2:1 (anak lelaki dua bahagian, anak perempuan satu bahagian) — asabah bi al-ghairi (PRD §12.5/§12.6).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],
        AsabahResolver::RULE_SONS_SON_ALONE => [
            'name' => 'Cucu lelaki — asabah (baki)',
            'explanation' => 'Cucu lelaki (anak lelaki kepada anak lelaki) bersendirian mengambil seluruh baki harta sebagai asabah bi al-nafsi — pola terpencil sahaja dalam engine versi ini (PRD §12.7, ADR-055 slice 1).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],
        AsabahResolver::RULE_SONS_SON_DAUGHTER => [
            'name' => 'Cucu lelaki + cucu perempuan — 2:1',
            'explanation' => 'Apabila cucu lelaki dan cucu perempuan (anak-anak kepada anak lelaki) hadir bersama, mereka berkongsi baki dengan nisbah 2:1 — asabah bi al-ghairi, satu generasi ke bawah (PRD §12.7, ADR-055 slice 1).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],
        AsabahResolver::RULE_FULL_BROTHER_ALONE => [
            'name' => 'Saudara lelaki seibu sebapa — asabah (baki)',
            'explanation' => 'Saudara lelaki seibu sebapa bersendirian mengambil seluruh baki harta sebagai asabah bi al-nafsi apabila tiada anak lelaki/bapa yang mendindingkannya (PRD §8.3/§12.11).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],
        AsabahResolver::RULE_FULL_SIBLING_PAIR => [
            'name' => 'Saudara seibu sebapa (lelaki + perempuan) — 2:1',
            'explanation' => 'Apabila saudara lelaki dan saudara perempuan seibu sebapa hadir bersama, mereka berkongsi baki dengan nisbah 2:1 — asabah bi al-ghairi (PRD §12.11).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],
        AsabahResolver::RULE_PATERNAL_BROTHER_ALONE => [
            'name' => 'Saudara lelaki sebapa — asabah (baki)',
            'explanation' => 'Saudara lelaki sebapa bersendirian mengambil seluruh baki harta sebagai asabah bi al-nafsi apabila tiada waris lebih dekat (anak lelaki/bapa/saudara seibu sebapa) yang mendindingkannya (PRD §12.12).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],
        AsabahResolver::RULE_PATERNAL_SIBLING_PAIR => [
            'name' => 'Saudara sebapa (lelaki + perempuan) — 2:1',
            'explanation' => 'Apabila saudara lelaki dan saudara perempuan sebapa hadir bersama, mereka berkongsi baki dengan nisbah 2:1 — asabah bi al-ghairi (PRD §12.12).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],
        AsabahResolver::RULE_FULL_SISTER_MA_AL_GHAIRI => [
            'name' => 'Saudara perempuan seibu sebapa — asabah ma al-ghairi',
            'explanation' => 'Saudara perempuan seibu sebapa menjadi asabah bersama anak perempuan (tanpa anak lelaki) — dia berkongsi baki harta dengan anak perempuan si mati (asabah ma al-ghairi) (PRD §12.11).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],
        AsabahResolver::RULE_PATERNAL_SISTER_MA_AL_GHAIRI => [
            'name' => 'Saudara perempuan sebapa — asabah ma al-ghairi',
            'explanation' => 'Saudara perempuan sebapa menjadi asabah bersama anak perempuan (tanpa anak lelaki) — berkongsi baki harta dengan anak perempuan si mati (asabah ma al-ghairi), subordinat kepada saudara seibu sebapa (PRD §12.12).',
            'source_ids' => ['SRC-MUFTIWP-ASABAH', 'SRC-MAIS-KFARAID'],
        ],

        // ---------------------------------------------------------- Residue
        'RESIDUE-SELANGOR-BAITULMAL-001' => [
            'name' => 'Baki — Baitulmal',
            'explanation' => 'Baki harta yang tiada waris berhak menerimanya disalurkan kepada Baitulmal di bawah profil Selangor — baki tidak diagihkan semula kepada waris fardu yang sedia ada (PRD §19.1).',
            'source_ids' => ['SRC-MAIS-BAITULMAL'],
        ],

        // ---------------------------------------------------------- Special
        'SPECIAL-AUL-001' => [
            'name' => "'Aul — pengurangan berkadar",
            'explanation' => 'Apabila jumlah bahagian fardu melebihi keseluruhan harta (contoh 1/2 + 2/3), semua bahagian dikurangkan secara berkadar supaya jumlah menjadi tepat — asal masalah dinaikkan kepada jumlah bahagian (PRD §14).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        'SPECIAL-UMARIYYATAIN-MOTHER-001' => [
            'name' => 'Umariyyatain — ibu 1/3 daripada baki',
            'explanation' => 'Dalam kes Umariyyatain (suami/isteri + ibu + bapa sahaja), ibu mendapat 1/3 daripada BAKI selepas bahagian pasangan, bukan 1/3 daripada jumlah — ini memastikan bahagian ibu tidak melebihi bahagian bapa (PRD §16).',
            'source_ids' => ['SRC-MAIS-UMARIYYATAIN'],
        ],
        'SPECIAL-UMARIYYATAIN-FATHER-001' => [
            'name' => 'Umariyyatain — bapa mengambil baki',
            'explanation' => 'Dalam kes Umariyyatain, bapa mengambil baki yang tinggal selepas bahagian pasangan dan bahagian ibu — sebagai asabah dalam corak khas ini (PRD §16).',
            'source_ids' => ['SRC-MAIS-UMARIYYATAIN'],
        ],
        'SPECIAL-MUSYTARIKAH-POOL-001' => [
            'name' => 'Musytarikah — kongsi 1/3 sama rata',
            'explanation' => 'Dalam kes Musytarikah, saudara seibu sebapa menyertai golongan adik-beradik seibu dalam kolektif 1/3 dan berkongsi SAMA RATA per orang, tanpa nisbah 2:1 antara lelaki dan perempuan (PRD §17).',
            'source_ids' => ['SRC-MAIS-MUSYTARIKAH'],
        ],
        'SPECIAL-GRANDFATHER-SIBLINGS-MUQASAMAH-001' => [
            'name' => 'Datuk bersama adik-beradik — muqasamah',
            'explanation' => 'Apabila datuk hadir bersama adik-beradik (seibu sebapa/sebapa, lelaki atau perempuan), datuk mengambil bahagian yang lebih besar antara 1/6 tetap, 1/3 daripada baki selepas waris fardu lain, atau muqasamah (berkongsi seperti seorang adik-beradik, saudara perempuan dikira separuh unit) (PRD §15.2/§15.3/§15.4).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        'SPECIAL-GRANDFATHER-SIBLINGS-RESIDUE-001' => [
            'name' => 'Adik-beradik — baki selepas bahagian datuk',
            'explanation' => 'Apabila datuk mengambil bahagiannya (1/6, 1/3-baki, atau muqasamah), adik-beradik yang hadir mengambil apa yang tinggal — lelaki sebagai asabah bi al-nafsi/bi al-ghairi, saudara perempuan tunggal (tiada saudara lelaki golongan sama) sebagai asabah bi al-ghairi diasobahkan oleh datuk (PRD §15.2/§15.3/§15.4).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        'SPECIAL-SIBLING-PATERNAL-TIER-BLOCKED-001' => [
            'name' => 'Adik-beradik sebapa terdinding oleh golongan seibu sebapa',
            'explanation' => 'Apabila adik-beradik seibu sebapa (lelaki atau perempuan) sudah mengambil peranan asabah/baki, golongan sebapa (lelaki atau perempuan) tidak mendapat apa-apa — keutamaan golongan seibu sebapa menghabiskan baki sebelum giliran golongan sebapa. Ini exhaustion keutamaan, bukan hijab total (PRD §12.11/§12.12).',
            'source_ids' => ['SRC-MAIS-KFARAID'],
        ],
        'SPECIAL-AKDARIYYAH-HUSBAND-001' => [
            'name' => 'Akdariyyah — suami 9/27',
            'explanation' => 'Kes Akdariyyah (suami + ibu + datuk + satu saudara perempuan): suami mendapat 9/27. Engine ini hanya mengira Akdariyyah apabila ia diaktifkan (dinyahaktifkan sehingga pengesahan Syariah — PRD §18).',
            'source_ids' => ['SRC-UM-ZAYD-SPECIAL-CASES'],
        ],
        'SPECIAL-AKDARIYYAH-MOTHER-001' => [
            'name' => 'Akdariyyah — ibu 6/27',
            'explanation' => 'Kes Akdariyyah: ibu mendapat 6/27. Dinilai sebagai corak khas di bawah kajian Zayd bin Thabit; engine versi ini menyahaktifkannya sehingga pengesahan Syariah (PRD §18).',
            'source_ids' => ['SRC-UM-ZAYD-SPECIAL-CASES'],
        ],
        'SPECIAL-AKDARIYYAH-GRANDFATHER-001' => [
            'name' => 'Akdariyyah — datuk 8/27',
            'explanation' => 'Kes Akdariyyah: datuk mendapat 8/27. Penilaian khusus corak ini adalah bidang yang masih memerlukan pengesahan Syariah sebelum diaktifkan dalam production (PRD §18.3).',
            'source_ids' => ['SRC-UM-ZAYD-SPECIAL-CASES'],
        ],
        'SPECIAL-AKDARIYYAH-SISTER-001' => [
            'name' => 'Akdariyyah — saudara perempuan 4/27',
            'explanation' => 'Kes Akdariyyah: satu saudara perempuan (seibu sebapa atau sebapa) mendapat 4/27. Corak khas ini dinyahaktifkan sehingga pengesahan Syariah (PRD §18).',
            'source_ids' => ['SRC-UM-ZAYD-SPECIAL-CASES'],
        ],

        // -------------------------------------------------------- Impediment
        'IMPEDIMENT-MURDER-DISQUALIFIED-001' => [
            'name' => 'Halangan — pembunuhan',
            'explanation' => 'Waris yang disahkan (oleh pihak berkuasa) telah membunuh si mati tidak berhak mewarisi — halangan pusaka yang menyingkirkannya daripada pembahagian (PRD §13.1).',
            'source_ids' => ['SRC-MAIS-HALANGAN'],
        ],
        'IMPEDIMENT-DIFFERENT_RELIGION-DISQUALIFIED-001' => [
            'name' => 'Halangan — beza agama',
            'explanation' => 'Saudara bukan Muslim yang disahkan tidak mewarisi harta faraid si mati Muslim — halangan pusaka berdasarkan perbezaan agama (PRD §13.2).',
            'source_ids' => ['SRC-MAIS-HALANGAN'],
        ],
        'IMPEDIMENT-APOSTASY-DISQUALIFIED-001' => [
            'name' => 'Halangan — murtad',
            'explanation' => 'Waris yang disahkan telah murtad (keluar daripada Islam) tidak berhak mewarisi harta faraid — halangan pusaka (PRD §13.1).',
            'source_ids' => ['SRC-MAIS-HALANGAN'],
        ],
        'IMPEDIMENT-SLAVERY_LEGACY-DISQUALIFIED-001' => [
            'name' => 'Halangan — perhambaan (sejarah)',
            'explanation' => 'Halangan pusaka perhambaan (SLAVERY_LEGACY) wujud dalam taksonomi tetapi bukan input pengguna moden yang praktikal — dipertanggungjawabkan hanya jika ia wujud dalam data dari sumber lain (PRD §3.1/§8.4).',
            'source_ids' => ['SRC-MAIS-HALANGAN'],
        ],
    ];

    public static function get(string $ruleId): ?array
    {
        return self::ALL[$ruleId] ?? null;
    }

    /**
     * @return array<string, array{name: string, explanation: string, source_ids: list<string>}>
     */
    public static function all(): array
    {
        return self::ALL;
    }
}
