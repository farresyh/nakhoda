# PRD — Modul Kalkulator Faraid Malaysia

**Document status:** Research-verified implementation draft  
**Version:** 0.9  
**Date:** 13 August 2026  
**Primary implementation target:** Claude / coding agent working inside the existing system repository  
**Initial rule profile:** `MY_SELANGOR_MAIS_SYAFII_V1`  

---

## 0. Document purpose

Dokumen ini mentakrifkan produk, domain model, calculation pipeline, rule behaviour, UX, data model, API contract, validation, test strategy, safety controls dan implementation boundaries untuk membina modul **Kalkulator Faraid Malaysia** yang deterministic, explainable dan boleh diaudit.

Dokumen ini dibina berdasarkan:

1. feature inventory dan screenshot rujukan aplikasi iFaraid yang diberikan oleh product owner;
2. sumber rasmi kerajaan Malaysia;
3. bahan rasmi E-FARAID / K-FARAID Majlis Agama Islam Selangor (MAIS);
4. Jabatan Mufti Wilayah Persekutuan;
5. e-Muamalat / JAKIM;
6. Jabatan Mufti negeri bagi isu jurisdiction-specific;
7. sumber akademik Malaysia hanya apabila sumber rasmi tidak menghuraikan kes khas dengan cukup terperinci.

### 0.1 Important implementation rule

Claude **MUST NOT infer, invent, simplify, or reinterpret hukum faraid** beyond rules explicitly specified in this document or in an approved rule source added later.

If a case is not covered with sufficient certainty, the system must return:

`REVIEW_REQUIRED`

instead of guessing a distribution.

### 0.2 Product positioning

The product is a **Faraid calculation and explanation aid**. It is not:

- a fatwa;
- a Perintah Faraid;
- a Sijil Faraid issued by Mahkamah Syariah;
- a substitute for estate administration proceedings;
- a substitute for a qualified faraid practitioner, Syariah authority, or court in disputed/complex cases.

The UI must consistently use language such as:

> Anggaran / simulasi pembahagian faraid berdasarkan maklumat yang dimasukkan dan profil hukum yang dipilih.

Do not label a calculator result as `Official Faraid Distribution`.

---

# 1. Product vision

Build a modern Malaysian faraid module that does more than output fractions.

The system must be able to:

1. collect deceased and heir information;
2. identify whether each person is potentially eligible, blocked (`mahjub`), disqualified, or requires review;
3. determine fixed shares (`fardu`);
4. determine residual inheritance (`asabah`);
5. apply hijab / pendindingan;
6. detect and calculate supported special cases;
7. calculate the net distributable estate before faraid when estate data is supplied;
8. calculate exact fractions and monetary values;
9. show a transparent calculation trace;
10. explain why each heir received, did not receive, or had a reduced share;
11. display a family/heir tree;
12. save and reopen cases;
13. support jurisdiction-aware rules;
14. retain a versioned audit trail of the rule profile used;
15. support future advanced workflows such as Munasakhat and Takharuj without corrupting the original entitlement calculation.

---

# 2. Product principles

## P-01 — Deterministic engine

The calculation result must come from deterministic rules, not generative AI.

Given identical:

- input;
- jurisdiction profile;
- rule version;

…the system must always return an identical result.

## P-02 — Exact arithmetic

Never use binary floating-point arithmetic as the authoritative representation of faraid shares.

Use exact rational arithmetic:

```text
numerator / denominator
```

Examples:

```text
1/8
7/24
8/27
```

Percentages are display values only.

## P-03 — Explainability

Every output must be traceable to one or more rule IDs.

Example:

```text
Full Brother
Status: BLOCKED
Blocked by: Son
Triggered Rule: HIJAB-DESC-001
Reason: Anak lelaki ialah waris yang lebih hampir dan mendindingkan saudara lelaki seibu sebapa.
```

## P-04 — Source traceability

Every domain rule must contain:

```text
rule_id
rule_version
jurisdiction
source_ids[]
status
```

No anonymous rules.

## P-05 — Jurisdiction-aware

Do not assume every ancillary inheritance rule is identical across all Malaysian states.

Initial production-grade profile:

```text
MY_SELANGOR_MAIS_SYAFII_V1
```

A generic profile may be offered for basic educational calculation only:

```text
MY_GENERIC_SYAFII_EDU_V1
```

If a state-sensitive rule is reached under the generic profile, return a warning or `REVIEW_REQUIRED` instead of silently selecting a state rule.

## P-06 — Original entitlement is immutable

Faraid entitlement and post-faraid settlement are separate concepts.

A Takharuj or mutual agreement must never overwrite the original entitlement.

Store:

```text
original_entitlement
settlement_adjustment
final_settlement
```

separately.

## P-07 — AI is explanation-only

If an AI assistant is added later:

```text
User -> Deterministic Faraid Engine -> Verified Structured Result -> AI Explanation
```

Never:

```text
User -> LLM -> LLM decides share
```

The AI may paraphrase already-calculated results but cannot create or modify share values.

---

# 3. Research conclusion and implementation confidence

## 3.1 Ready to implement under `MY_SELANGOR_MAIS_SYAFII_V1`

The following are sufficiently supported for implementation using official Malaysian/Selangor sources:

- standard heir groups;
- fardu shares;
- asabah bi al-nafsi;
- asabah bi al-ghairi;
- asabah ma al-ghairi;
- Hijab Nuqsan;
- Hijab Hirman;
- standard spouse / parents / descendants calculations;
- sibling calculations;
- `‘Aul`;
- Umariyyatain / Gharrawain;
- Musytarikah;
- paternal grandfather with full/paternal siblings using the Zayd bin Thabit method documented by MAIS;
- Mu'adah as a tagged sub-case of grandfather + full/paternal sibling calculation;
- Baitulmal treatment for residue/no-heir situations in the Selangor profile;
- Munasakhat domain concept;
- Takharuj domain concept and consent requirement;
- estate-before-faraid workflow;
- basic inheritance impediments: killing, difference of religion, apostasy; slavery is retained only as a historical domain rule and not exposed as a normal modern input.

## 3.2 Implementable but production-disabled pending qualified Syariah review

### Akdariyyah

The iFaraid screenshots and Malaysian academic materials are consistent with the Zayd bin Thabit / Syafie treatment, but this research pass did not locate a dedicated current Malaysian religious-authority page that should be treated as a nationwide operational rule.

Therefore:

```text
feature_flag: AKDARIYYAH_ENABLED
initial_value: false
requires_scholar_signoff: true
```

The engine may implement and test the rule behind the flag, but it must not silently apply it in production until approved for the selected jurisdiction profile.

## 3.3 Jurisdiction-dependent; do not globally auto-apply

### Wasiat Wajibah

A national Muzakarah decision permits a defined wasiat wajibah arrangement for qualifying grandchildren, capped at one-third under stated conditions. However, state-level implementation/status is not uniform; an official Negeri Sembilan page records the relevant decision as `Tidak Diwartakan`.

Therefore:

```text
feature: WASIAT_WAJIBAH
mode: jurisdiction_plugin
MY_GENERIC_SYAFII_EDU_V1: advisory_only
MY_SELANGOR_MAIS_SYAFII_V1: disabled unless a verified Selangor-specific implementation rule is added
```

Do not infer applicability merely from the user's state.

### Radd / residue policy

The initial Selangor profile must follow the MAIS Baitulmal treatment specified in this PRD. Do not implement a universal generic `radd()` function and apply it nationwide.

Residue policy must be configurable per jurisdiction profile.

---

# 4. Scope

## 4.1 In scope — Version 1

### Core calculator

- create calculation;
- deceased gender;
- jurisdiction profile;
- heir input by relationship/count;
- optional named-person mode;
- heir grouping: Main / Alternate / Secondary;
- eligibility assessment;
- impediment checks;
- hijab;
- fard;
- asabah;
- `‘Aul`;
- Umariyyatain;
- Musytarikah;
- grandfather-with-siblings calculation;
- Mu'adah tagging;
- Selangor Baitulmal residue policy;
- exact fraction result;
- percentage result;
- optional monetary estate distribution;
- calculation table;
- heir/family tree;
- explanations;
- source trace;
- save/load case;
- rule version display.

### Estate module

- gross asset total;
- itemised assets;
- items marked not part of estate;
- funeral-related estate expenses;
- debt/liability deductions;
- harta sepencarian confirmed allocation;
- validated wasiat amount;
- net distributable estate;
- warnings for unresolved ownership/claim issues.

### Case governance

- `DRAFT`;
- `CALCULATED`;
- `REVIEW_REQUIRED`;
- `VERIFIED_INTERNAL` if the user's organisation later has a qualified reviewer;
- immutable calculation snapshots.

## 4.2 Phase 2

- full Munasakhat chained-case UI;
- Takharuj settlement workflow;
- consent recording;
- advanced case document upload;
- PDF case report;
- practitioner review workflow;
- multiple state rule profiles;
- Akdariyyah after sign-off;
- verified state-specific Wasiat Wajibah plugins.

## 4.3 Out of scope for automatic determination

The calculator must not independently adjudicate:

- whether a homicide legally qualifies as an inheritance impediment;
- disputed religion/apostasy status;
- disputed paternity/nasab;
- validity of marriage;
- validity of divorce/iddah inheritance circumstances;
- validity of hibah;
- ownership disputes;
- validity/quantum of harta sepencarian;
- validity of a wasiat in a disputed case;
- simultaneous-death evidential questions;
- missing-person legal status;
- unborn-child legal/medical status;
- intersex/ambiguous-sex inheritance determination;
- any court-level factual dispute.

These inputs must be supplied as a confirmed fact from a competent source or route the case to `REVIEW_REQUIRED`.

---

# 5. Personas

## Persona A — General public

Goal: quickly understand an estimated faraid share based on known heirs.

Needs:

- simple heir selector;
- plain Malay explanations;
- no requirement to understand `asabah`, `asal masalah`, etc.;
- clear warnings that results are estimates.

## Persona B — Estate administrator / internal staff

Goal: record a case, estate deductions, calculate and retain an auditable trace.

Needs:

- named heirs;
- estate breakdown;
- review flags;
- exact fractions;
- rule/source trace;
- version history.

## Persona C — Qualified reviewer / practitioner

Future role.

Goal: validate case inputs and verify calculation output.

Needs:

- source evidence;
- rule trace;
- override prevention;
- approval record;
- ability to mark unresolved legal questions.

---

# 6. Main user journeys

## 6.1 Quick calculation

```text
Dashboard
  -> New Faraid Calculation
  -> Deceased Gender
  -> Jurisdiction / State
  -> Heir Counts
  -> Review
  -> Calculate
  -> Result
       - Eligible heirs
       - Blocked heirs
       - Exact fraction
       - Percentage
       - Special case badge
       - Calculation explanation
       - Family tree
       - Sources / assumptions
```

Estate amount is optional.

If no estate value is entered, the result remains fraction/percentage only.

## 6.2 Estate calculation

```text
New Case
  -> Deceased Profile
  -> Assets
  -> Ownership / Estate Inclusion
  -> Funeral Expenses
  -> Debts
  -> Confirmed Harta Sepencarian
  -> Validated Wasiat
  -> Net Distributable Estate
  -> Heirs
  -> Faraid Engine
  -> Monetary Distribution
```

## 6.3 Saved case

```text
Cases
  -> Open Case
  -> View latest snapshot
  -> Edit input
  -> Recalculate
  -> Create new immutable calculation snapshot
```

Never mutate a prior final calculation snapshot in place.

---

# 7. Information architecture

```text
FARAID MODULE
|
|-- Dashboard
|-- New Calculation
|   |-- Deceased
|   |-- Estate
|   |-- Heirs
|   |-- Review
|   `-- Result
|
|-- Cases
|   |-- Draft
|   |-- Calculated
|   `-- Review Required
|
|-- Knowledge Centre
|   |-- Pengenalan Faraid
|   |-- Waris Fardu
|   |-- Waris Asabah
|   |-- Hijab / Pendindingan
|   |-- 'Aul
|   |-- Umariyyatain
|   |-- Musytarikah
|   |-- Datuk bersama saudara
|   |-- Mu'adah
|   |-- Munasakhat
|   `-- Takharuj
|
`-- Rule / Source Information
    |-- Active Profile
    |-- Version
    `-- Sources
```

The Knowledge Centre content is separate from the calculation engine, although both may reference the same rule/source IDs.

---

# 8. Heir taxonomy

The initial UI uses the practical heir structure reflected by MAIS K-Faraid.

## 8.1 Main heirs (`WARIS_UTAMA`)

```text
HUSBAND
WIFE
FATHER
MOTHER
SON
DAUGHTER
```

`WIFE` must support multiple wives as a collective fixed-share class, with the class share divided equally among qualifying wives.

## 8.2 Alternate heirs (`WARIS_GANTI`)

```text
PATERNAL_GRANDFATHER
PATERNAL_GRANDMOTHER
MATERNAL_GRANDMOTHER
SONS_SON
SONS_DAUGHTER
SONS_SONS_SON
SONS_SONS_DAUGHTER
```

The domain model should be generation-aware so additional valid male-line descendant levels can be represented without adding a new database column per generation.

Recommended structure:

```text
relation_family: MALE_LINE_DESCENDANT
sex: MALE | FEMALE
generation: 2 | 3 | ...
```

## 8.3 Secondary heirs (`WARIS_KEDUA`)

```text
FULL_BROTHER
PATERNAL_BROTHER
MATERNAL_BROTHER
FULL_SISTER
PATERNAL_SISTER
MATERNAL_SISTER
FULL_BROTHERS_SON
PATERNAL_BROTHERS_SON
FATHERS_FULL_BROTHER
FATHERS_PATERNAL_BROTHER
FATHERS_FULL_BROTHERS_SON
FATHERS_PATERNAL_BROTHERS_SON
```

The domain can support further agnatic descendants as needed, but the UI should only expose verified practical categories for V1.

## 8.4 Legacy/historical category

`WALA` / manumission-related inheritance is part of classical heir taxonomy but is not a practical modern consumer input.

Do not expose it in the normal V1 UI.

If encountered in a specialist case:

```text
status: UNSUPPORTED_SPECIALIST_CASE
```

## 8.5 V1 heir-input cardinality and Malay UI mapping

The two iFaraid `Senarai Waris` screenshots supplied during product research do not add any new V1 heir classes beyond Sections 8.1-8.3. They do, however, clarify the expected input behaviour and Malay labels. Treat the following as UI/input-schema guidance, not as the source of faraid law. Canonical calculation logic must continue to use the enum values above and the verified rule profile.

### Main heirs

| Canonical enum | Malay UI label | V1 input behaviour |
|---|---|---|
| `HUSBAND` | Suami | Show only when deceased is female; single-selection `0/1` |
| `WIFE` | Isteri | Show only when deceased is male; aggregate wife count; reference UI exposes `0-4` |
| `FATHER` | Bapa | Single-selection `0/1` |
| `MOTHER` | Ibu | Single-selection `0/1` |
| `SON` | Anak (L) / Anak Lelaki | Integer counter `0+` |
| `DAUGHTER` | Anak (P) / Anak Perempuan | Integer counter `0+` |

### Alternate heirs

| Canonical enum | Malay UI label | V1 input behaviour |
|---|---|---|
| `PATERNAL_GRANDFATHER` | Bapa kepada Bapa (Datuk) | Single-selection `0/1` |
| `PATERNAL_GRANDMOTHER` | Ibu kepada Bapa (Nenek) | Single-selection `0/1` |
| `MATERNAL_GRANDMOTHER` | Ibu kepada Ibu (Nenek) | Single-selection `0/1` |
| `SONS_SON` | Anak Lelaki kepada Anak Lelaki (Cucu) | Integer counter `0+` |
| `SONS_DAUGHTER` | Anak Perempuan kepada Anak Lelaki (Cucu) | Integer counter `0+` |

Deeper valid male-line descendant generations remain represented by the generation-aware domain model from Section 8.2 rather than by adding one database column per generation.

### Secondary heirs

| Canonical enum | Malay UI label observed in reference | Legacy abbreviation/alias |
|---|---|---|
| `FULL_BROTHER` | Saudara Lelaki Seibu Sebapa | SIBL |
| `PATERNAL_BROTHER` | Saudara Lelaki Sebapa | SBL |
| `MATERNAL_BROTHER` | Saudara Lelaki Seibu | SIL |
| `FULL_SISTER` | Saudara Perempuan Seibu Sebapa | SIBP |
| `PATERNAL_SISTER` | Saudara Perempuan Sebapa | SBP |
| `MATERNAL_SISTER` | Saudara Perempuan Seibu | SIP |
| `FULL_BROTHERS_SON` | Anak Lelaki kepada SIBL (Anak saudara) | legacy UI alias only |
| `PATERNAL_BROTHERS_SON` | Anak Lelaki kepada SBL (Anak saudara) | legacy UI alias only |
| `FATHERS_FULL_BROTHER` | SIBL kepada Bapa (Ayah saudara) | legacy UI alias only |
| `FATHERS_PATERNAL_BROTHER` | SBL kepada Bapa (Ayah saudara) | legacy UI alias only |
| `FATHERS_FULL_BROTHERS_SON` | Anak Lelaki kepada SIBL kepada Bapa (Sepupu) | legacy UI alias only |
| `FATHERS_PATERNAL_BROTHERS_SON` | Anak Lelaki kepada SBL kepada Bapa (Sepupu) | legacy UI alias only |

All secondary-heir rows use a non-negative integer count in V1 unless a later verified domain rule imposes a stricter factual cardinality.

### Implementation notes

1. Do not use legacy abbreviations such as `SIBL`, `SBL`, `SIL`, `SIBP`, `SBP`, or `SIP` as database or calculation-engine identifiers. They may be retained only as localization aliases/search keywords if useful.
2. The spouse row must react to deceased sex; do not show both `HUSBAND` and `WIFE` simultaneously.
3. Parent/grandparent rows are person-presence selectors, while child/sibling/agnatic-descendant rows are aggregate counters in quick-calculator mode.
4. CASE_MODE may expand any aggregate count into named person records without changing the underlying heir taxonomy.
5. A UI count being accepted does not itself make that person eligible. Hijab, impediment, proximity, special-case, and jurisdiction rules still run after input normalization.

---

# 9. Person-level factual status

A relationship alone is not sufficient.

Each named heir may contain:

```yaml
person_id: string
name: string | null
heir_type: enum
sex: MALE | FEMALE
alive_at_deceased_death: YES | NO | UNKNOWN
religion_status: MUSLIM | NON_MUSLIM | DISPUTED | UNKNOWN
lineage_status: CONFIRMED | DISPUTED | UNKNOWN
impediment_status: NONE | CONFIRMED | DISPUTED | UNKNOWN
impediment_type: MURDER | APOSTASY | DIFFERENT_RELIGION | OTHER | null
source_confirmation: string | null
```

### Rule

Only confirmed facts may automatically change legal entitlement in `CASE_MODE`.

If a high-impact factual status is `DISPUTED` or `UNKNOWN`, return `REVIEW_REQUIRED`.

Quick calculator mode may assume:

- selected heir was alive at death;
- Muslim;
- valid relationship;
- no impediment;

and must explicitly display these assumptions.

---

# 10. Estate-before-faraid model

## 10.1 Principle

Do not calculate monetary inheritance directly from `gross_asset_value`.

The monetary base is:

```text
NET_DISTRIBUTABLE_ESTATE
```

## 10.2 Calculation structure

```text
Gross identified assets
- assets / portions confirmed not owned by deceased
- confirmed surviving-spouse harta sepencarian portion
- funeral / burial expenses chargeable to estate
- confirmed debts / liabilities
- valid estate-level obligations
- validated executable wasiat amount
= Net distributable estate for faraid
```

### Important modelling note

Harta sepencarian is an ownership determination, not a faraid share and not merely a generic debt.

Store it separately:

```text
claim_type: HARTA_SEPENCARIAN
status: PENDING | CONFIRMED | REJECTED
confirmed_amount
confirmation_reference
```

Only `CONFIRMED` amount is deducted automatically in final case mode.

## 10.3 Assets

Recommended fields:

```yaml
asset_id: string
type: CASH | BANK | PROPERTY | VEHICLE | INVESTMENT | KWSP | TAKAFUL | OTHER
description: string
estimated_value: Money
estate_status: INCLUDED | EXCLUDED | PENDING_REVIEW
ownership_fraction: Rational
source_reference: string | null
```

Do not infer that every death-related payment is estate property.

The UI should provide `Pending review` for uncertain assets.

## 10.4 Funeral expenses

Store separately from general debts.

```yaml
expense_type: FUNERAL
amount: Money
status: CONFIRMED | PENDING
```

Only confirmed values affect final case mode.

## 10.5 Debts

```yaml
debt_type: BANK | PERSONAL | ZAKAT | NAZAR | OTHER
amount: Money
status: CONFIRMED | DISPUTED | PENDING
```

`DISPUTED` or `PENDING` debt prevents the system from labelling the monetary result final.

## 10.6 Wasiat

The calculator must not self-certify a disputed wasiat.

Store:

```yaml
wasiat_amount: Money
validation_status: NONE | VALIDATED | PENDING | DISPUTED
beneficiary_is_heir: YES | NO | UNKNOWN
heirs_consented_if_required: YES | NO | NOT_APPLICABLE | UNKNOWN
```

If validity depends on consent or a jurisdiction-specific legal determination and it is unresolved:

```text
REVIEW_REQUIRED
```

## 10.7 Wasiat Wajibah

Separate from ordinary wasiat.

Never activate from generic estate input.

It belongs to a jurisdiction-specific preprocessing rule pack.

---

# 11. Core inheritance concepts

## 11.1 Fardu

Fardu is an exact share prescribed for qualifying heirs.

Supported canonical fixed shares:

```text
1/2
1/3
2/3
1/4
1/6
1/8
```

and the special:

```text
1/3 of residue
```

for Umariyyatain.

## 11.2 Asabah

Supported classes:

```text
ASABAH_BI_AL_NAFSI
ASABAH_BI_AL_GHAIRI
ASABAH_MA_AL_GHAIRI
```

### Asabah bi al-nafsi

Agnatic heirs receive all when alone or the residue after fixed shares, subject to proximity/priority.

Core priority directions:

```text
male descendants
-> father / qualifying paternal grandfather
-> full/paternal brothers and their male-line descendants
-> paternal uncles and their male-line descendants
```

The engine must resolve nearer/stronger agnates before more remote agnates.

### Asabah bi al-ghairi

Supported paired patterns include:

```text
SON + DAUGHTER
SONS_SON + compatible SONS_DAUGHTER
FULL_BROTHER + FULL_SISTER
PATERNAL_BROTHER + PATERNAL_SISTER
```

Distribution within the asabah pool:

```text
male weight = 2
female weight = 1
```

### Asabah ma al-ghairi

A qualifying full sister or paternal sister may become asabah in the presence of qualifying female descendant(s), where the required blockers/conditions are absent.

Do not confuse this with asabah bi al-ghairi.

## 11.3 Hijab / Pendindingan

Two classes:

```text
HIJAB_NUQSAN
HIJAB_HIRMAN
```

### Hijab Nuqsan

Heir remains entitled but share reduces due to another heir.

Examples:

```text
Husband: 1/2 -> 1/4 when qualifying descendant exists
Wife class: 1/4 -> 1/8 when qualifying descendant exists
Mother: 1/3 -> 1/6 with qualifying descendants or multiple siblings
```

### Hijab Hirman

Heir is completely blocked by a nearer/stronger heir.

Examples:

```text
Father blocks paternal grandfather
Son blocks more remote male-line descendants at the relevant level
Nearer agnate blocks more remote agnate
```

Six practical heir classes must not be marked completely blocked merely because another heir exists:

```text
SON
DAUGHTER
FATHER
MOTHER
HUSBAND
WIFE
```

They may still be affected by other validity/impediment rules or share reduction.

---

# 12. Fixed-share requirements

These rules describe the initial supported Syafie/MAIS profile. They still run through hijab and special-case detection; do not code them as isolated if/else statements that ignore dependency order.

## 12.1 Husband

```text
No qualifying descendant -> 1/2
Qualifying descendant exists -> 1/4
```

Only one husband is valid for a female deceased case.

## 12.2 Wife / wives

```text
No qualifying descendant -> wives collectively 1/4
Qualifying descendant exists -> wives collectively 1/8
```

If there is more than one qualifying wife, divide the collective spouse fraction equally.

## 12.3 Mother

Normal rule:

```text
No qualifying descendant AND no multiple qualifying sibling-presence condition -> 1/3
Qualifying descendant OR multiple siblings present -> 1/6
```

### Critical implementation detail

The sibling-presence condition that reduces the mother's share is not to be calculated only after final sibling eligibility is determined.

Maintain an explicit pre-hijab fact such as:

```text
sibling_presence_count_for_mother
```

because siblings may affect the mother's fraction even when another heir later blocks the siblings from receiving a share.

Special case:

```text
UMARIYYATAIN -> 1/3 of residue after spouse share
```

## 12.4 Father

High-level supported behaviour:

```text
No qualifying descendant -> ASABAH
Male descendant exists -> 1/6 fixed
Female-descendant-only case -> 1/6 + eligible residue
```

The exact residual stage must follow asabah priority and special-case processing.

## 12.5 Daughter(s)

```text
One daughter, no son -> 1/2
Two or more daughters, no son -> collectively 2/3
Son present -> daughter(s) become ASABAH_BI_AL_GHAIRI with son(s), 2:1 weighting
```

## 12.6 Son(s)

Son is a primary asabah heir.

```text
Son alone after fixed shares -> takes residue
Sons + daughters -> share residue with 2:1 weights
```

## 12.7 Son's daughter / male-line granddaughter

This is generation-sensitive.

The V1 engine must support verified patterns including:

- single qualifying son's daughter receiving 1/2 when no nearer descendant changes/blocks the entitlement;
- multiple qualifying son's daughters receiving 2/3 collectively under the applicable conditions;
- 1/6 complement with one daughter in the applicable case;
- asabah with a qualifying male-line counterpart at the appropriate degree;
- blockage by nearer male descendant where applicable.

Do not implement this family using a single flat `sons_daughter_count` rule. Use generation/proximity.

All deeper-generation combinations must have explicit golden tests before enabled.

## 12.8 Paternal grandfather

When father exists:

```text
PATERNAL_GRANDFATHER -> BLOCKED_BY_FATHER
```

Without father, standard father-like patterns can apply in basic descendant cases, except where the grandfather coexists with full/paternal siblings; then use the dedicated grandfather-sibling engine in Section 15.

## 12.9 Grandmothers

Support verified maternal and paternal grandmother rules with their documented blockers.

At minimum:

- maternal grandmother is blocked by mother;
- paternal grandmother is blocked by mother and, under the active profile, by father as specified by the source rules;
- qualifying grandmother fixed share pool is 1/6 according to applicable combinations.

Do not combine all grandmother nodes blindly; use lineage and proximity.

## 12.10 Maternal sibling(s)

When qualifying and no blocking descendant/male ascendant:

```text
One maternal sibling -> 1/6
Two or more maternal siblings -> collectively 1/3
```

Within this maternal-sibling pool, male and female share equally, not 2:1.

This equality is particularly important in Musytarikah.

## 12.11 Full sister(s)

Supported patterns include:

- one qualifying full sister -> 1/2 under applicable absence conditions;
- two or more -> collectively 2/3 under applicable absence conditions;
- with full brother -> ASABAH_BI_AL_GHAIRI, 2:1;
- with qualifying female descendant -> potentially ASABAH_MA_AL_GHAIRI;
- subject to ascendant/descendant and stronger-heir blockers.

## 12.12 Paternal sister(s)

Supported patterns parallel the verified paternal-sibling rules, but are subordinate to full siblings and relevant ascendants/descendants.

Include the verified 1/6 complement case with one full sister where applicable.

---

# 13. Inheritance impediments

## 13.1 Supported conceptual impediments

```text
MURDER
DIFFERENT_RELIGION
APOSTASY
SLAVERY_LEGACY
```

### Product safety rule

The calculator must not adjudicate whether the factual/legal criteria for an impediment are proven.

Use:

```yaml
impediment:
  type: MURDER
  determination: CONFIRMED_BY_AUTHORITY | DISPUTED | UNKNOWN
```

Only `CONFIRMED_BY_AUTHORITY` can automatically disqualify in a formal case workflow.

Quick mode may omit these questions and state assumption `No inheritance impediment declared`.

## 13.2 Different religion

Under the active Muslim faraid profile, a confirmed non-Muslim relative does not inherit the Muslim deceased's faraid estate.

Do not apply this to non-Muslim estate law; that is a different product/domain.

---

# 14. ‘Aul engine

## 14.1 Trigger

After assigning applicable fard shares:

```text
sum(fard shares) > 1
```

then `‘Aul` is required.

## 14.2 Behaviour

Normalize the fard shares proportionally by increasing the common denominator / asal masalah to the sum of shares.

Known supported MAIS patterns include:

```text
6 -> 7, 8, 9, 10
12 -> 13, 15, 17
24 -> 27
```

Do not encode only those transformations as a lookup table. The rational algorithm should work generally, while golden tests validate these canonical cases.

## 14.3 Asabah

If fard shares exhaust the estate after `‘Aul`, asabah receives zero residue.

## 14.4 Golden example

Input heir classes:

```text
2 daughters
husband
father
mother
```

Original fixed-share base:

```text
12
```

Shares total to 15, so final distribution:

```text
Daughters collectively: 8/15
Husband: 3/15
Father: 2/15
Mother: 2/15
```

Tag:

```text
special_case: AUL
```

---

# 15. Grandfather with full/paternal siblings

Use the Zayd bin Thabit method documented by MAIS for the active profile.

## 15.1 Trigger

```text
PATERNAL_GRANDFATHER exists
FATHER absent
AND one or more FULL_BROTHER / FULL_SISTER / PATERNAL_BROTHER / PATERNAL_SISTER exist
```

Maternal siblings are blocked by the paternal grandfather in this scenario.

## 15.2 Without other fard heirs

Grandfather receives whichever is greater:

```text
1/3 of total estate
OR
muqasamah
```

## 15.3 With other fard heirs

After other fard shares, grandfather receives whichever is greater among:

```text
1/6 of total estate
1/3 of residue
muqasamah
```

## 15.4 Muqasamah

For the comparison stage, grandfather participates as if a male brother, subject to the profile's weighting rules.

With sisters, this can make sisters participate in the asabah grouping for the comparison.

## 15.5 Full vs paternal siblings

When full and paternal siblings coexist, paternal siblings may be temporarily counted in the grandfather competition as required by the Zayd/MAIS method. After the grandfather share is determined, sibling priority returns to its normal relationship strength.

Do not permanently promote paternal siblings over full siblings.

## 15.6 Mu'adah

Treat Mu'adah as a **detected explanatory subtype** of the grandfather + full/paternal sibling engine, not as an unrelated calculator.

The essence to preserve in implementation:

- paternal sibling(s) can be counted during the grandfather share comparison;
- the counting can reduce the grandfather's result;
- after the grandfather's share is determined, the paternal sibling can still be blocked by a stronger full sibling.

Example golden case:

```text
Grandfather
1 Full Brother
1 Paternal Brother
```

Expected under the active profile:

```text
Grandfather: 1/3
Full Brother: 2/3
Paternal Brother: 0 (blocked in final sibling priority)
Special tag: MUADAH
```

---

# 16. Umariyyatain / Gharrawain

## 16.1 Trigger A

```text
Deceased: male
Heirs: wife/wives + mother + father
No descendant causing spouse-share change
No other heir altering the canonical case
```

Result for one wife class:

```text
Wife: 1/4
Mother: 1/3 of residue = 1/4 total
Father: residue = 1/2
```

## 16.2 Trigger B

```text
Deceased: female
Heirs: husband + mother + father
No descendant
No other heir altering the canonical case
```

Result:

```text
Husband: 1/2
Mother: 1/3 of residue = 1/6 total
Father: residue = 1/3
```

Tag:

```text
special_case: UMARIYYATAIN
```

Do not use the mother's normal 1/3-of-total rule in these two canonical cases.

---

# 17. Musytarikah

## 17.1 Trigger pattern

Under the active profile, detect the MAIS Musytarikah pattern involving:

```text
Husband
Mother OR qualifying grandmother
2 or more maternal siblings
1 or more full brother(s), with or without full sister(s)
```

and the underlying eligibility conditions that allow maternal siblings to receive their 1/3 fixed pool and leave no normal residue for the full brother.

## 17.2 Treatment

The full sibling group joins the maternal sibling group in the 1/3 pool.

The shared 1/3 pool is divided **equally per person**, male and female equally for this special case.

Do not apply normal 2:1 asabah weighting inside the Musytarikah shared pool.

## 17.3 Golden example

```text
Husband
Mother
2 Maternal Sisters
1 Full Brother
```

Expected:

```text
Husband: 1/2
Mother: 1/6
Shared sibling pool: 1/3
Each of the 3 siblings: 1/9
Special tag: MUSYTARIKAH
```

---

# 18. Akdariyyah

## 18.1 Status

```text
implemented_for_test: yes
production_enabled: no
requires_scholar_signoff: yes
```

## 18.2 Canonical test case

```text
Husband
Mother
Paternal Grandfather
1 Full Sister OR applicable paternal sister variant
```

Zayd/Syafie academic formulation to retain as golden test:

```text
Husband: 9/27
Mother: 6/27
Grandfather: 8/27
Sister: 4/27
```

## 18.3 Runtime behaviour before sign-off

If the pattern is detected and the feature flag is disabled:

```json
{
  "status": "REVIEW_REQUIRED",
  "detected_case": "AKDARIYYAH",
  "calculation_preview_available": false
}
```

The system may expose an internal test preview in non-production environments only.

---

# 19. Residue and Baitulmal — Selangor profile

## 19.1 Policy

For `MY_SELANGOR_MAIS_SYAFII_V1`, after fixed shares and valid asabah allocation, a remainder that does not go to an eligible heir under the profile is routed to:

```text
BAITULMAL
```

Do not auto-`radd` the remainder to existing fard heirs under this profile.

## 19.2 Examples

### One daughter only

```text
Daughter: 1/2
Baitulmal: 1/2
```

### Husband + mother only

```text
Husband: 1/2
Mother: 1/3
Baitulmal: 1/6
```

### No eligible heir

```text
Baitulmal: 1/1
```

## 19.3 Architecture

Residue handling must be a profile strategy:

```text
ResiduePolicy.apply(context)
```

not embedded into the core fixed-share engine.

Future profiles may define different verified treatment.

---

# 20. Munasakhat

## 20.1 Definition for product model

Munasakhat occurs when an heir of an earlier deceased dies before the earlier estate is distributed, causing that heir's entitlement to become part of the later deceased's estate.

## 20.2 Data architecture

Do not attempt to flatten multi-death cases into one heir list.

Use linked estate cases:

```text
Estate Case A
  -> Heir X entitlement
       -> X dies before distribution
            -> Estate Case B
                 includes X's entitlement from Case A as an asset
```

Recommended fields:

```yaml
parent_case_id: string | null
origin_entitlement_id: string | null
death_sequence: integer
```

## 20.3 V1

V1 may display educational content and detect that a case requires Munasakhat.

Full chained monetary settlement is Phase 2 unless the existing system specifically prioritises it.

---

# 21. Takharuj

## 21.1 Principle

Takharuj happens after the original entitlement is known.

Never recalculate history as if the withdrawing heir did not exist.

Incorrect:

```text
remove heir -> rerun faraid -> call result takharuj
```

Correct:

```text
calculate original faraid entitlement
-> freeze entitlement snapshot
-> record consensual settlement
-> produce final settlement view
```

## 21.2 Consent

A settlement differing from faraid must retain explicit consent data for all parties required by the selected settlement form.

## 21.3 Suggested model

```yaml
settlement_id: string
calculation_snapshot_id: string
type: TAKHARUJ
status: DRAFT | CONSENT_PENDING | AGREED | CANCELLED
participants: []
withdrawals: []
compensation: []
consent_records: []
```

## 21.4 Views

Always show:

```text
Original Faraid Entitlement
Settlement Adjustment
Final Agreed Distribution
```

separately.

---

# 22. Lineage-sensitive / sensitive cases

## 22.1 Adopted child

Adoption alone must not be represented as a blood-based faraid relationship.

The system may provide educational guidance that estate planning instruments such as valid hibah/wasiat are separate from automatic faraid entitlement.

Do not allow the user to select `ADOPTED_CHILD` and then map it to `SON` or `DAUGHTER` automatically.

## 22.2 Child with disputed / non-standard nasab

Do not ask a consumer-facing calculator to decide legal nasab from dates or allegations.

If the user's case depends on nasab:

```text
lineage_status: CONFIRMED_BY_AUTHORITY | DISPUTED | UNKNOWN
```

A disputed or unknown status results in `REVIEW_REQUIRED`.

The Knowledge Centre can explain that inheritance through the maternal line may differ from paternal inheritance depending on legally recognised nasab, but runtime entitlement must depend on confirmed case facts.

---

# 23. Rule-engine execution pipeline

The engine should be a pure domain function independent of UI and database.

Recommended conceptual API:

```text
calculateFaraid(input, ruleProfile) -> CalculationResult
```

Execution order:

```text
1. Validate input schema
2. Normalize heir instances / counts
3. Establish raw relationship facts
4. Establish raw descendant / ascendant / sibling-presence facts
5. Check unresolved high-impact factual/legal statuses
6. Apply confirmed inheritance impediments
7. Apply Hijab Hirman / heir priority
8. Detect special-case patterns
9. Assign normal fard shares
10. Apply special fixed-share modifications where required
11. Apply grandfather-sibling comparison engine if triggered
12. Calculate asabah pools and priority
13. Apply 'Aul when fixed shares exceed unity
14. Allocate valid residue to asabah
15. Apply jurisdiction residue policy (e.g. Baitulmal)
16. Normalize exact fractions
17. Validate accounting invariants
18. Convert exact shares to percentages for display
19. Convert to monetary amounts if net estate is supplied
20. Build ordered calculation trace
21. Build explanations
22. Return warnings / review status
```

### Important

Some conditions must use **raw presence** rather than post-hijab entitlement.

Example:

```text
siblings can influence the mother's share before those siblings are later blocked from receiving
```

Therefore stage ordering is a domain requirement, not an implementation detail.

---

# 24. Rule object schema

Use version-controlled rules.

Example:

```yaml
rule_id: HIJAB-AGNATE-SON-FULLBROTHER-001
name: Son blocks full brother
profile: MY_SELANGOR_MAIS_SYAFII_V1
version: 1
status: ACTIVE
priority: 300
when:
  son_count_gt: 0
  full_brother_count_gt: 0
then:
  target: FULL_BROTHER
  inheritance_status: BLOCKED
  share: 0
  blocked_by: SON
explanation_key: heir.full_brother.blocked_by_son
source_ids:
  - SRC-MAIS-KFARAID-HIJAB
```

Another example:

```yaml
rule_id: FARD-WIFE-CHILD-001
name: Wife class receives one eighth with qualifying descendant
profile: MY_SELANGOR_MAIS_SYAFII_V1
version: 1
status: ACTIVE
when:
  wife_count_gt: 0
  qualifying_descendant_exists: true
then:
  target_class: WIFE
  share_method: FARD
  collective_share: 1/8
source_ids:
  - SRC-MAIS-WARIS-FARDU
```

Do not execute free-form textual rules dynamically. Rule files/config may describe metadata, but core mathematical actions must be represented by tested typed functions/enums.

---

# 25. Exact arithmetic specification

## 25.1 Rational type

Use a normalized rational value:

```text
Rational(numerator: bigint, denominator: bigint)
```

Invariant:

```text
denominator > 0
gcd(abs(numerator), denominator) = 1
```

Required operations:

```text
add
subtract
multiply
divide
compare
min
max
isZero
isOne
```

## 25.2 Monetary conversion

Fractions remain authoritative.

For Malaysian Ringgit:

1. convert net distributable estate to integer sen;
2. multiply exact rational by total sen;
3. calculate floor values and remainders;
4. allocate unavoidable residual cents deterministically using a documented rounding strategy;
5. store both exact rational entitlement and settled cent amount.

Recommended display strategy:

- exact fraction;
- percentage rounded for display only;
- RM amount to 2 decimals;
- a `rounding_adjustment_sen` field where a cent-level adjustment is necessary.

Total distributed sen must exactly equal net distributable estate sen.

Never let independent per-heir decimal rounding create a total larger/smaller than the estate.

---

# 26. Calculation result schema

Conceptual response:

```json
{
  "status": "CALCULATED",
  "profile": "MY_SELANGOR_MAIS_SYAFII_V1",
  "profileVersion": "1.0.0",
  "caseFlags": ["AUL"],
  "assumptions": [],
  "warnings": [],
  "netEstate": {
    "currency": "MYR",
    "sen": "60000000"
  },
  "heirs": [
    {
      "heirType": "MOTHER",
      "status": "ELIGIBLE",
      "method": "FARD",
      "originalShare": "1/6",
      "finalShare": "2/15",
      "percentageDisplay": "13.3333",
      "amountSen": "8000000",
      "ruleIds": ["..."],
      "explanationKeys": ["..."]
    }
  ],
  "blockedHeirs": [],
  "residueRecipient": null,
  "trace": [],
  "sourceIds": []
}
```

If state-sensitive ambiguity exists:

```json
{
  "status": "REVIEW_REQUIRED",
  "blockingIssues": [
    {
      "code": "JURISDICTION_RULE_UNVERIFIED",
      "feature": "WASIAT_WAJIBAH"
    }
  ]
}
```

---

# 27. Calculation trace

Every calculation should generate a human-readable and machine-readable ordered trace.

Example:

```text
01 INPUT
   Deceased: Male
   Wife x1
   Son x1
   Full Brother x1

02 DESCENDANT FACT
   Qualifying descendant exists: YES

03 HIJAB
   Full Brother blocked by Son
   Rule: HIJAB-AGNATE-SON-FULLBROTHER-001

04 FARD
   Wife receives 1/8 because qualifying descendant exists

05 ASABAH
   Son receives residue 7/8

06 VALIDATION
   1/8 + 7/8 = 1
```

Trace items:

```yaml
sequence: integer
stage: enum
rule_id: string | null
message_key: string
data: object
source_ids: []
```

---

# 28. UI requirements

## 28.1 Step 1 — Maklumat Si Mati

Fields:

```text
Jantina si mati *
Tarikh kematian (optional for quick mode; recommended in case mode)
Negeri / jurisdiction * for jurisdiction-dependent final output
Calculation mode: Quick | Case
```

Validation:

- male deceased cannot have `HUSBAND`;
- female deceased cannot have `WIFE`;
- contradictory spouse data is a hard input error.

## 28.2 Step 2 — Harta Pusaka

Allow `Skip amount` for fraction-only calculation.

When enabled:

```text
Assets
Excluded / Pending assets
Harta Sepencarian
Funeral Expenses
Debts
Wasiat
Net Estate Preview
```

Each adjustment must show status:

```text
Confirmed
Pending
Disputed
```

If monetary base is unresolved, the system may still calculate **fractions only** while withholding final RM amounts.

## 28.3 Step 3 — Senarai Waris

Provide two input experiences:

### A. List mode

Grouped:

```text
Waris Utama
Waris Ganti
Waris Kedua
```

### B. Family tree mode

Interactive hierarchy showing relationship to deceased.

List mode is the canonical input; family tree can be another view over the same underlying model.

## 28.4 Step 4 — Semakan

Display:

- deceased profile;
- jurisdiction;
- net estate status;
- heir counts;
- unresolved facts;
- assumptions;
- special-case preview warnings where safe.

Example:

```text
Potential special case detected: Datuk bersama saudara.
Calculation will use the active Selangor/MAIS rule profile.
```

## 28.5 Step 5 — Result

### Summary

```text
Status
Rule profile + version
Net distributable estate
Special-case badges
Total entitlement = 100%
```

### Entitlement table

Columns:

```text
Waris
Status
Cara Mewarisi
Bahagian Asal
Bahagian Akhir
Peratus
Nilai RM
```

Optional advanced columns:

```text
Asal Masalah
Saham
Tashih / adjusted share
```

Do not force advanced terminology on a general user; reveal it under `Butiran Pengiraan`.

### Blocked / disqualified section

Never silently hide heirs.

Example:

```text
Saudara Lelaki Seibu Sebapa
Status: Terdinding / Mahjub
Sebab: Terdinding oleh Anak Lelaki
Share: 0
```

If the user wants, `Hide blocked heirs` may be a display preference only.

### Why this result?

Every heir row has expandable:

```text
Mengapa bahagian ini?
```

Show:

- rule type;
- condition;
- blocker if any;
- special-case involvement;
- source name.

### Family tree

Status representation:

```text
Eligible
Eligible but reduced
Asabah
Blocked
Disqualified
Review required
```

Do not rely on colour alone; include icon/text for accessibility.

### Disclaimer

Always visible at bottom of result:

```text
Pengiraan ini ialah simulasi berdasarkan maklumat yang diberikan dan profil hukum yang dinyatakan. Ia bukan Perintah/Sijil Faraid Mahkamah Syariah. Kes yang mempunyai pertikaian fakta atau hukum hendaklah dirujuk kepada pihak berautoriti.
```

---

# 29. Knowledge Centre

Content discovered in the iFaraid reference is useful, but the new system should not copy copyrighted wording.

Create original explanatory content grounded in approved sources.

Required topics:

```text
Pengenalan Ilmu Faraid
Waris Fardu
Waris Asabah
Asabah Bi al-Nafsi
Asabah Bi al-Ghairi
Asabah Ma al-Ghairi
Hijab Nuqsan
Hijab Hirman
'Aul
Datuk bersama Saudara
Umariyyatain
Musytarikah
Mu'adah
Akdariyyah (show 'requires expert verification' until enabled)
Munasakhat
Takharuj
Baitulmal / residue under selected profile
```

Each article must show:

```text
Jurisdiction / profile relevance
Source list
Last reviewed date
```

---

# 30. Case persistence model

Recommended tables/entities.

## 30.1 `faraid_cases`

```text
id
case_number
owner_id
mode
status
deceased_gender
death_date
jurisdiction_code
rule_profile_id
created_at
updated_at
```

## 30.2 `faraid_case_heirs`

```text
id
case_id
person_name
heir_type
relation_generation
sex
alive_at_death_status
religion_status
lineage_status
impediment_type
impediment_determination
metadata
```

For anonymous quick cases, aggregate counts may be stored instead of person names.

## 30.3 `faraid_assets`

```text
id
case_id
type
description
value_sen
ownership_numerator
ownership_denominator
estate_status
review_status
```

## 30.4 `faraid_obligations`

```text
id
case_id
type
amount_sen
status
reference
```

Types:

```text
FUNERAL
DEBT
HARTA_SEPENCARIAN
WASIAT
OTHER_VERIFIED
```

## 30.5 `faraid_calculation_snapshots`

Immutable.

```text
id
case_id
engine_version
rule_profile_id
rule_profile_version
input_hash
input_json
result_json
created_at
created_by
```

## 30.6 `faraid_rule_sources`

```text
id
authority
title
domain
jurisdiction
source_tier
reviewed_at
notes
```

## 30.7 `faraid_settlements`

Phase 2; separate from snapshot.

---

# 31. API contract

## 31.1 Calculate

```text
POST /api/faraid/calculate
```

Conceptual input:

```json
{
  "profile": "MY_SELANGOR_MAIS_SYAFII_V1",
  "deceased": {
    "gender": "MALE"
  },
  "heirs": [
    {"type": "WIFE", "count": 1},
    {"type": "SON", "count": 1},
    {"type": "DAUGHTER", "count": 1},
    {"type": "FULL_BROTHER", "count": 1}
  ],
  "estate": {
    "netDistributableSen": "60000000"
  }
}
```

Conceptual output:

```json
{
  "status": "CALCULATED",
  "profile": "MY_SELANGOR_MAIS_SYAFII_V1",
  "heirs": [],
  "blockedHeirs": [],
  "specialCases": [],
  "trace": [],
  "warnings": [],
  "sources": []
}
```

## 31.2 Validate-only

```text
POST /api/faraid/validate
```

Returns contradictions, missing jurisdiction, unresolved high-risk facts, and unsupported patterns without performing a final calculation.

## 31.3 Rule profile

```text
GET /api/faraid/profiles
GET /api/faraid/profiles/:id
```

Frontend must not hard-code active rule version.

---

# 32. Validation and invariants

## 32.1 Input invariants

- heir count is a non-negative integer;
- husband max 1;
- spouse type consistent with deceased gender;
- same named person cannot appear twice;
- person marked dead before deceased cannot be counted as direct heir;
- unresolved high-impact facts are surfaced;
- negative asset/debt amounts prohibited;
- excluded assets do not enter distributable estate.

## 32.2 Calculation invariants

For every `CALCULATED` result:

```text
all shares >= 0
all final fraction denominators > 0
sum(heir final shares + jurisdiction residue recipient share) = 1
blocked heir share = 0
disqualified heir share = 0
```

If net estate exists:

```text
sum(final distributed sen) = net estate sen
```

## 32.3 Determinism

```text
hash(input + profileVersion + engineVersion)
```

must uniquely reproduce the same structured result.

---

# 33. Golden test suite

The following are minimum acceptance tests, not the complete set.

## FT-001 — Wife + son + daughter

Input:

```text
Wife x1
Son x1
Daughter x1
```

Expected:

```text
Wife: 1/8
Residue: 7/8 to children at 2:1
Son: 7/12
Daughter: 7/24
Total: 1
```

## FT-002 — Umariyyatain: husband

```text
Husband
Mother
Father
```

Expected:

```text
Husband: 1/2
Mother: 1/6
Father: 1/3
Tag: UMARIYYATAIN
```

## FT-003 — Umariyyatain: wife

```text
Wife
Mother
Father
```

Expected:

```text
Wife: 1/4
Mother: 1/4
Father: 1/2
Tag: UMARIYYATAIN
```

## FT-004 — Daughter only, Selangor profile

```text
Daughter: 1/2
Baitulmal: 1/2
```

## FT-005 — Husband + mother, Selangor profile

```text
Husband: 1/2
Mother: 1/3
Baitulmal: 1/6
```

## FT-006 — Daughter + full sister

Expected:

```text
Daughter: 1/2
Full Sister: 1/2 as ASABAH_MA_AL_GHAIRI
```

## FT-007 — ‘Aul canonical

Input:

```text
2 Daughters
Husband
Father
Mother
```

Expected:

```text
Daughters collectively: 8/15
Husband: 3/15
Father: 2/15
Mother: 2/15
Tag: AUL
```

## FT-008 — Musytarikah

Input:

```text
Husband
Mother
2 Maternal Sisters
1 Full Brother
```

Expected:

```text
Husband: 1/2
Mother: 1/6
Sibling shared pool: 1/3
Each sibling: 1/9
Tag: MUSYTARIKAH
```

## FT-009 — Grandfather + one full brother

No other fard heirs.

Expected:

```text
Muqasamah comparison wins
Grandfather: 1/2
Full Brother: 1/2
```

## FT-010 — Grandfather + three full brothers

Expected:

```text
Grandfather: 1/3
Full Brothers collectively: 2/3
Each full brother: 2/9
```

## FT-011 — Mu'adah

```text
Grandfather
1 Full Brother
1 Paternal Brother
```

Expected:

```text
Grandfather: 1/3
Full Brother: 2/3
Paternal Brother: 0
Tag: MUADAH
```

## FT-012 — Akdariyyah behind flag

```text
Husband
Mother
Paternal Grandfather
1 Full Sister
```

Internal golden expected:

```text
Husband: 9/27
Mother: 6/27
Grandfather: 8/27
Full Sister: 4/27
```

Production expected while flag disabled:

```text
REVIEW_REQUIRED
Tag: AKDARIYYAH
```

## FT-013 — One maternal sibling

Example under Selangor residue profile:

```text
Husband
1 Maternal Brother
```

Expected:

```text
Husband: 1/2
Maternal Brother: 1/6
Baitulmal: 1/3
```

provided all maternal-sibling eligibility conditions are met.

## FT-014 — Three maternal siblings mixed sex

Expected qualifying sibling pool:

```text
Collectively: 1/3
Each: 1/9
```

No male/female 2:1 weighting.

## FT-015 — Daughter + mother + father

Expected:

```text
Daughter: 1/2
Mother: 1/6
Father: 1/6 fixed + 1/6 residue = 1/3
```

## FT-016 — Two daughters + mother + father

Expected:

```text
Daughters collectively: 2/3
Mother: 1/6
Father: 1/6
Total: 1
```

## FT-017 — No eligible heirs, Selangor

Expected:

```text
Baitulmal: 1/1
```

## FT-018 — Son blocks full brother

```text
Wife
Son
Full Brother
```

Expected:

```text
Wife: 1/8
Son: 7/8 asabah
Full Brother: 0, BLOCKED_BY_SON
```

## FT-019 — Father blocks paternal grandfather

Expected:

```text
Paternal Grandfather: 0, BLOCKED_BY_FATHER
```

Remaining shares depend on other heirs.

## FT-020 — Mother reduced by multiple siblings even if sibling entitlement later blocked

Build at least one verified fixture in which:

- multiple siblings are present;
- another heir blocks their final entitlement;
- their raw presence still triggers the mother's reduced share.

This test is mandatory because incorrect execution order is a common engine risk.

## FT-021 — Different religion, confirmed

A confirmed non-Muslim relative in a Muslim deceased case:

```text
status: DISQUALIFIED
share: 0
```

then remaining estate recalculates using the active profile.

## FT-022 — Disputed impediment

```text
impediment: MURDER
status: DISPUTED
```

Expected:

```text
REVIEW_REQUIRED
```

No final share is issued based on a guess.

## FT-023 — Estate arithmetic

```text
Gross assets: RM500,000
Confirmed harta sepencarian removed: RM100,000
Funeral expenses: RM5,000
Debts: RM45,000
Validated wasiat: RM30,000
```

Expected net estate:

```text
RM320,000
```

The test is accounting-only and does not validate the legal validity of the supplied deductions.

## FT-024 — Cent conservation

Use an estate amount that does not divide evenly among shares.

Expected:

```text
sum(distributed_sen) == net_estate_sen
```

with recorded deterministic rounding adjustment.

## FT-025 — Munasakhat linkage

Create Case A where Heir X receives an entitlement, then Case B for X's death before distribution.

Expected:

```text
Case A entitlement remains immutable
X's entitlement becomes an asset of Case B
No value is duplicated or lost
```

---

# 34. Test strategy

## 34.1 Rule coverage

Every active `rule_id` must have at least:

```text
1 positive test
1 negative / non-trigger test
```

High-risk rules require boundary and interaction tests.

## 34.2 Golden-source comparison

Create golden fixtures derived from official worked examples from:

- MAIS K-Faraid;
- official special-case pages;
- Mufti explanations where numeric examples exist.

Record the source ID on the test itself.

## 34.3 Property tests

Required properties:

```text
share conservation
no negative shares
determinism
blocked/disqualified share zero
spouse collective share conservation
2:1 weighting conservation where applicable
Musytarikah equal sibling weighting
```

## 34.4 Mutation testing / regression protection

Where supported by the repo stack, run mutation tests over the domain engine or create deliberate regression fixtures for:

- swapped spouse fractions;
- incorrect mother sibling threshold;
- incorrect full-vs-paternal sibling priority;
- improper use of floats;
- accidental generic radd;
- wrong special-case order.

## 34.5 Production gate

No rule profile can be marked production-ready until:

```text
all active rule IDs have tests
all golden tests pass
all invariants pass
source register complete
qualified domain reviewer signs off the profile
```

---

# 35. Error / review model

Do not treat all uncertainty as a validation error.

Use distinct outcomes:

```text
INPUT_ERROR
CALCULATED
REVIEW_REQUIRED
UNSUPPORTED_CASE
```

## Examples

### `INPUT_ERROR`

```text
Male deceased + husband selected
Negative heir count
```

### `REVIEW_REQUIRED`

```text
Disputed paternity
Unverified state-sensitive Wasiat Wajibah
Akdariyyah while production flag disabled
Disputed homicide impediment
Pending harta sepencarian affecting monetary estate
```

### `UNSUPPORTED_CASE`

```text
A specialist inheritance relationship not represented by the active engine version
```

For `REVIEW_REQUIRED`, the UI should explain *why* rather than merely blocking calculation.

---

# 36. Rule profile design

## 36.1 `MY_SELANGOR_MAIS_SYAFII_V1`

Purpose:

- first complete implementation profile;
- follows official MAIS K-Faraid/Selangor treatment for covered rules;
- Baitulmal residue policy;
- Zayd method for grandfather with full/paternal siblings;
- Musytarikah enabled;
- Umariyyatain enabled;
- ‘Aul enabled;
- Mu'adah detected within grandfather-sibling engine;
- Akdariyyah disabled pending sign-off;
- Wasiat Wajibah not auto-applied unless a separate verified rule addition explicitly enables it.

## 36.2 `MY_GENERIC_SYAFII_EDU_V1`

Purpose:

- simple educational scenarios;
- standard fard/asabah/hijab;
- cannot silently decide state-specific residue or statutory/fatwa-implementation questions.

When such a question affects result:

```text
REVIEW_REQUIRED
```

## 36.3 Future profile requirements

Before adding another state:

1. identify current state religious authority source;
2. verify residue/Baitulmal/radd handling;
3. verify Wasiat Wajibah status;
4. verify special-case treatment;
5. record gazette/fatwa status where relevant;
6. create state-specific golden tests;
7. domain reviewer signs off;
8. release as a new immutable profile version.

---

# 37. Source hierarchy

Use source tiers for rule governance.

## Tier A — Official Malaysian authorities

Priority sources:

- Majlis Agama Islam Selangor (MAIS) E-FARAID / K-FARAID for the initial Selangor profile;
- Jabatan Mufti Wilayah Persekutuan;
- e-Muamalat / JAKIM and national Muzakarah material;
- relevant State Mufti / Fatwa authorities;
- JKPTG;
- MyGovernment for current administrative/product positioning.

## Tier B — Recognised Malaysian academic specialist sources

Use only to supplement gaps in official rule exposition, especially specialist named cases.

Examples include peer-reviewed Jurnal Syariah / Universiti Malaya and USIM specialist publications.

## Tier C — Existing applications

iFaraid and other calculators may be used for:

```text
feature discovery
UX comparison
calculation comparison during QA
```

but **not as the legal/domain source of truth**.

---

# 38. Source register — initial

The implementation repository should turn this into a machine-readable/source-controlled register.

## SRC-MYGOV-FARAID-CALCULATOR

**Authority:** MyGovernment / JKPTG service listing  
**Purpose:** Establishes that the government calculator is a simulation/estimated distribution tool and uses Main/Alternate/Second heir input grouping.  
**Status:** Approved product-positioning source.

## SRC-MYGOV-PRE-ESTATE

**Authority:** MyGovernment  
**Purpose:** Pre-distribution workflow: identify assets, debts, harta sepencarian, valid will/hibah, eligible heirs, Syariah Court verification where needed.  
**Status:** Approved process source.

## SRC-MAIS-KFARAID

**Authority:** Majlis Agama Islam Selangor, E-FARAID / K-FARAID  
**Purpose:** heir taxonomy, fard, asabah, hijab, ‘Aul, named special cases, calculation examples.  
**Status:** Primary domain source for the initial Selangor rule profile.

## SRC-MAIS-WARIS-FARDU

**Authority:** MAIS E-FARAID  
**Purpose:** canonical fixed shares and fard-heir descriptions.  
**Status:** Approved.

## SRC-MAIS-BAITULMAL

**Authority:** MAIS E-FARAID  
**Purpose:** Selangor Baitulmal as final recipient where no heir / applicable residue remains.  
**Status:** Approved for Selangor profile only.

## SRC-MAIS-UMARIYYATAIN

**Authority:** MAIS E-FARAID  
**Purpose:** two Umariyyatain worked cases.  
**Status:** Approved.

## SRC-MAIS-MUSYTARIKAH

**Authority:** MAIS E-FARAID  
**Purpose:** Musytarikah trigger and equal sharing of the 1/3 sibling pool.  
**Status:** Approved.

## SRC-MAIS-TAKHARUJ

**Authority:** MAIS E-FARAID  
**Purpose:** Takharuj concept, forms and consent principle.  
**Status:** Approved domain concept.

## SRC-MAIS-MUNASAKHAT

**Authority:** MAIS E-FARAID  
**Purpose:** chained death / inherited entitlement becoming later estate.  
**Status:** Approved domain concept.

## SRC-MUFTIWP-ASABAH

**Authority:** Jabatan Mufti Wilayah Persekutuan  
**Purpose:** independent confirmation of fard/asabah and three asabah classifications / agnatic priority.  
**Status:** Approved corroborating source.

## SRC-MAIS-HALANGAN

**Authority:** MAIS E-FARAID  
**Purpose:** inheritance impediments: killing, different religion, apostasy, slavery.  
**Status:** Approved concept; factual determination still external to calculator.

## SRC-JAKIM-WASIAT-WAJIBAH

**Authority:** e-Muamalat / national Muzakarah record  
**Purpose:** national Muzakarah treatment of qualifying grandchildren and one-third cap.  
**Status:** Advisory; not sufficient by itself to auto-enable in every state.

## SRC-MUFTINS-WASIAT-WAJIBAH

**Authority:** Jabatan Mufti Kerajaan Negeri Sembilan  
**Purpose:** demonstrates state-level implementation/status consideration; page records the decision as not gazetted.  
**Status:** Jurisdiction-governance evidence.

## SRC-UM-ZAYD-SPECIAL-CASES

**Authority:** Jurnal Syariah / Universiti Malaya, Zahari Mahad Musa  
**Purpose:** supplemental specialist discussion of Zayd bin Thabit approaches including named special faraid cases.  
**Status:** Tier B; Akdariyyah still requires qualified production sign-off.

---

# 39. Security and privacy

## 39.1 Data minimisation

Quick calculator does not require:

- NRIC;
- full address;
- document scans;
- phone number.

Do not collect them unnecessarily.

## 39.2 Named case data

If Case Mode stores identifiable people:

- apply existing system authentication;
- role-based access;
- audit log;
- encryption in transit and at rest according to existing platform standards;
- avoid exposing private case URLs publicly;
- separate public calculator state from authenticated case storage.

## 39.3 Calculation integrity

A user may edit input but must not manually edit engine-generated fractions in a calculation snapshot.

Any practitioner correction must be expressed as corrected input/rule profile and a new calculation snapshot, not an arbitrary share override.

---

# 40. Non-functional requirements

## NFR-01 Performance

Normal calculation should feel instantaneous to a user.

The domain calculation has no network dependency after the rule profile is loaded.

## NFR-02 Offline determinism

The engine must not require calling a Mufti website, AI model, or external calculator at runtime.

Sources are governance metadata, not runtime dependencies.

## NFR-03 Accessibility

- keyboard-accessible heir controls;
- labels for status colour;
- readable fractions;
- no essential information conveyed by colour alone.

## NFR-04 Internationalisation

Initial UI:

```text
Malay: required
English: architecture-ready
Arabic terms: displayed with Malay explanation where relevant
```

Do not translate domain enum names stored in database; localise display strings only.

## NFR-05 Auditability

A saved result must preserve:

```text
engine version
rule profile
rule profile version
input snapshot
result snapshot
source IDs
calculation timestamp
```

---

# 41. Analytics

Privacy-preserving product analytics may track:

```text
calculation_started
calculation_completed
review_required
special_case_detected
knowledge_article_opened
case_saved
```

Do not send names, heir identities, asset values, or sensitive case details into generic analytics properties.

Useful aggregate metrics:

- completion rate;
- most common input validation failure;
- percentage of calculations that reach review-required;
- special-case frequency;
- source/explanation expansion rate.

---

# 42. Implementation architecture

Claude must first inspect the existing repository and conform to its language/framework conventions.

Do not rewrite the host application stack merely to implement this PRD.

Recommended logical separation regardless of framework:

```text
src/
  faraid/
    domain/
      types
      rational
      heir-taxonomy
      facts
      hijab
      fard
      asabah
      special-cases
      residue-policy
      engine
      invariants
    profiles/
      MY_SELANGOR_MAIS_SYAFII_V1
      MY_GENERIC_SYAFII_EDU_V1
    explanations/
    tests/
      unit
      golden
      property
```

The domain layer should have **zero dependency on frontend components**.

Where possible, it should also avoid database dependency so calculations can be unit-tested as pure functions.

---

# 43. Suggested internal domain types

```text
HeirType
HeirStatus
ShareMethod
SpecialCase
JurisdictionProfile
RuleId
SourceId
Rational
MoneySen
CalculationStatus
ReviewIssue
```

Example enums:

```text
HeirStatus:
  ELIGIBLE
  BLOCKED
  DISQUALIFIED
  REVIEW_REQUIRED

ShareMethod:
  FARD
  ASABAH_BI_AL_NAFSI
  ASABAH_BI_AL_GHAIRI
  ASABAH_MA_AL_GHAIRI
  FARD_PLUS_ASABAH
  SPECIAL
  BAITULMAL
```

---

# 44. Development sequence for Claude

Claude should implement in this order.

## Gate 1 — Domain foundation

- exact Rational type;
- heir enum/taxonomy;
- normalized input;
- facts model;
- calculation result model;
- invariants.

Do not build complex UI before this passes unit tests.

## Gate 2 — Standard fard + primary hijab

Implement and test:

- husband/wife;
- mother/father;
- son/daughter;
- primary descendant effects;
- primary blocking.

## Gate 3 — Secondary heirs + asabah

Implement:

- grandchildren with generation model;
- grandmothers/grandfather basic;
- full/paternal/maternal siblings;
- male agnatic priority;
- three asabah classes.

## Gate 4 — Special calculations

Implement:

- ‘Aul;
- Umariyyatain;
- grandfather with siblings;
- Mu'adah detection;
- Musytarikah;
- Selangor Baitulmal residue.

Akdariyyah code may exist behind disabled feature flag.

## Gate 5 — Estate module

Implement exact monetary base and deductions with review statuses.

## Gate 6 — UI

Build the stepper, heir list, result table, tree, explanations and source panel against stable domain contracts.

## Gate 7 — Persistence

Add saved cases and immutable snapshots.

## Gate 8 — Golden-source QA

Cross-check all golden fixtures and complete rule/source mapping.

No production release before domain sign-off.

---

# 45. Claude implementation constraints

Claude must obey the following while coding:

1. **Do not search the internet and silently add a rule to production code.** New rules require source registration and tests.
2. **Do not use an LLM to calculate shares.**
3. **Do not use JavaScript/IEEE float as authoritative share arithmetic.**
4. **Do not hard-code percentages where exact fractions are available.**
5. **Do not hide blocked heirs from the result model.**
6. **Do not treat Takharuj as deletion of an heir before calculation.**
7. **Do not automatically apply Wasiat Wajibah nationwide.**
8. **Do not implement generic Radd for the Selangor profile.**
9. **Do not auto-decide disputed nasab, murder, harta sepencarian, wasiat validity, or similar factual/legal issues.**
10. **Do not overwrite an old calculation when case inputs change. Create a new snapshot.**
11. **Every active rule must have `source_ids` and tests.**
12. **Every final calculated result must satisfy share/money conservation invariants.**
13. **If domain support is incomplete, fail safely with `REVIEW_REQUIRED` or `UNSUPPORTED_CASE`.**

---

# 46. Acceptance criteria

The V1 feature is accepted only when all of the following are true.

## Calculation correctness

- exact fractions are used;
- all mandatory golden tests pass;
- active rules are fully source-mapped;
- all final shares sum exactly to one including Baitulmal/residue recipient;
- monetary amounts sum exactly to the net estate;
- repeated calculation is deterministic.

## Explainability

- every eligible heir has a reason/method;
- every blocked heir has blocker/reason where applicable;
- every special case is identified;
- user can inspect the rule/source used;
- rule profile/version is visible.

## Safety

- uncertain jurisdiction-sensitive case cannot silently receive a guessed result;
- disputed legal facts route to review;
- result disclaimer is visible;
- system does not claim court authority;
- AI does not calculate or alter shares.

## UX

- a general user can complete a standard spouse/parent/child calculation without knowing Arabic faraid terminology;
- advanced terms are available as explanations;
- list input and result work on mobile;
- blocked heirs remain discoverable;
- estate amount is optional.

## Engineering

- domain engine is independently testable;
- no frontend business-rule duplication;
- rule profile is versioned;
- saved calculations are immutable snapshots;
- CI runs the full faraid test suite.

---

# 47. Definition of done for domain sign-off

Before labelling the calculator `production verified`, product owner should obtain review from a qualified Malaysian faraid/Syariah practitioner for at minimum:

1. heir taxonomy;
2. all fixed-share conditions;
3. full Hijab matrix;
4. asabah priority matrix;
5. grandson/granddaughter generation rules;
6. grandmother combinations;
7. grandfather-with-sibling rules;
8. Musytarikah;
9. Mu'adah;
10. Akdariyyah decision and production status;
11. Selangor Baitulmal residue treatment;
12. jurisdiction strategy;
13. whether/when a specific state profile should support Wasiat Wajibah;
14. all golden expected outputs.

The reviewer should approve a **specific immutable rule-profile version**, not merely the UI.

---

# 48. Product owner decisions already resolved by this PRD

The implementation team does not need to ask these questions again unless product owner explicitly changes direction:

```text
Calculation must be deterministic: YES
AI computes faraid: NO
AI may explain verified result later: YES
Result is official court order: NO
Show blocked heirs: YES
Family tree: YES
Calculation table: YES
Save cases: YES
Estate amount required: NO
Estate module supported: YES
Jurisdiction-aware design: YES
Initial complete profile: Selangor / MAIS Syafie
Generic nationwide state-sensitive assumptions: NO
Baitulmal residue for Selangor profile: YES
Generic Radd in Selangor profile: NO
Umariyyatain: YES
'Aul: YES
Musytarikah: YES
Grandfather + siblings: YES
Mu'adah: YES, as special subtype
Akdariyyah: IMPLEMENT BEHIND FLAG, production off until sign-off
Munasakhat: architecture now, full workflow Phase 2
Takharuj: post-entitlement workflow, Phase 2
Wasiat Wajibah: jurisdiction plugin only; no nationwide auto-apply
```

---

# 49. Recommended first production scope

For a safe launch, ship in this order:

### Release 1A — Core calculator

- `MY_SELANGOR_MAIS_SYAFII_V1`;
- fraction-only + optional estate amount;
- all normal heirs in supported taxonomy;
- hijab/fard/asabah;
- ‘Aul;
- Umariyyatain;
- Musytarikah;
- grandfather-with-siblings + Mu'adah;
- Selangor Baitulmal;
- explanations + source trace;
- family tree;
- saved calculation.

### Release 1B — Estate workflow

- assets;
- deductions;
- harta sepencarian status;
- wasiat status;
- net estate;
- monetary allocation;
- immutable case snapshots.

### Release 2 — Advanced settlement

- Munasakhat;
- Takharuj;
- reviewer workflow;
- report/export.

### Release 3 — Jurisdiction expansion

Add other state profiles one at a time after source verification and domain sign-off.

---

# 50. Final implementation statement

The core idea of this product is not:

```text
input family -> formula -> percentage
```

It is:

```text
confirmed case facts
-> jurisdiction-aware rule profile
-> deterministic heir eligibility engine
-> fard / hijab / asabah / special-case engine
-> exact rational calculation
-> jurisdiction residue policy
-> auditable result
-> plain-language explanation
-> optional estate monetary distribution
```

The calculation engine is the authoritative computational component.

The UI, Knowledge Centre, family tree, reports and future AI assistant are consumers of that engine and must never maintain competing calculation logic.

---

# Appendix A — Minimum rule-matrix families to create during implementation

Claude should create a machine-readable or typed rule inventory for at least:

```text
FARD-SPOUSE-*
FARD-MOTHER-*
FARD-FATHER-*
FARD-DAUGHTER-*
FARD-SONS_DAUGHTER-*
FARD-GRANDMOTHER-*
FARD-MATERNAL_SIBLING-*
FARD-FULL_SISTER-*
FARD-PATERNAL_SISTER-*

HIJAB-DESCENDANT-*
HIJAB-ASCENDANT-*
HIJAB-SIBLING-*
HIJAB-AGNATE-*
HIJAB-GRANDMOTHER-*

ASABAH-NAFSI-*
ASABAH-BILGHAIRI-*
ASABAH-MAALGHAIRI-*

SPECIAL-AUL-*
SPECIAL-UMARIYYATAIN-*
SPECIAL-MUSYTARIKAH-*
SPECIAL-GRANDFATHER-SIBLINGS-*
SPECIAL-MUADAH-*
SPECIAL-AKDARIYYAH-*

RESIDUE-SELANGOR-BAITULMAL-*

ESTATE-ASSET-*
ESTATE-DEBT-*
ESTATE-SEPENCARIAN-*
ESTATE-WASIAT-*

REVIEW-JURISDICTION-*
REVIEW-NASAB-*
REVIEW-IMPediment-*
```

No family is considered complete simply because one rule exists.

---

# Appendix B — Research gaps that must remain visible

These are not permission for Claude to improvise. They are explicit governance items.

1. **Akdariyyah:** obtain qualified production sign-off and preferably a directly applicable state-authority source before enabling.
2. **Wasiat Wajibah:** verify each state separately; national Muzakarah material alone does not mean identical state implementation.
3. **Residue/Radd outside Selangor:** must be verified state by state.
4. **Rare/complex lineage combinations:** add only with explicit rule tests and source references.
5. **Contested factual cases:** remain external legal/Syariah determinations.
6. **Administrative/legal process changes:** keep outside core calculation engine wherever possible because agency thresholds/procedures can change over time.

---

# Appendix C — Source-governance rule

When a future developer proposes a change to a faraid rule, the pull request must include:

```text
- rule ID(s) changed
- reason
- authority/source
- jurisdiction
- source status / gazette status where relevant
- old expected result
- new expected result
- added/updated golden tests
- domain reviewer approval if high-risk
```

A UI request must never be used as justification to change a domain calculation rule.

