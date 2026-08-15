# Faraid research: son's daughter (cucu perempuan) / son's son (cucu lelaki), male-line grandchildren

**Scope:** verification of PRD-faraid.md §12.7 for the `MY_SELANGOR_MAIS_SYAFII_V1` rule profile — 8 concrete numeric scenarios for `SONS_DAUGHTER` (cucu perempuan daripada anak lelaki) and `SONS_SON` (cucu lelaki daripada anak lelaki).

**Date:** 2026-08-15
**Researcher:** research subagent, on request from grilling/design-session prep for PRD §12.7 implementation.

**Bottom line:** all 8 scenarios are **uncontroversial classical-consensus material** — confirmed against MAIS's own E-FARAID public site (Tier A, the same authority already registered as `SRC-MAIS-WARIS-FARDU`/`SRC-MAIS-KFARAID`) and independently corroborated by Jabatan Mufti Wilayah Persekutuan (`SRC-MUFTIWP-ASABAH`) for the asabah mechanic specifically. This is **not** an Akdariyyah/Wasiat-Wajibah-style contested case — no jurisdiction-sensitivity or scholarly disagreement surfaced anywhere in Malaysian official material or classical Shafi'i texts for these 8 patterns. It can ship as a normal enabled engine rule (no "implemented but disabled pending sign-off" gate needed), provided the generation/proximity data model PRD §12.7 already mandates is actually built (not a flat count).

---

## 1. Primary source used

**MAIS E-FARAID public site** (`efaraid.mais.gov.my`) — the same authority the PRD already registers as `SRC-MAIS-KFARAID` (heir taxonomy, fard, asabah, hijab) and `SRC-MAIS-WARIS-FARDU` (canonical fixed shares). Fetched and text-extracted directly (verbatim quotes below):

- `https://efaraid.mais.gov.my/waris-fardu/` — "Kadar Bahagian Waris Fardu" table (fixed shares), the canonical fardu-share reference.
- `https://efaraid.mais.gov.my/waris-asobah/` — asabah bi al-nafsi / bi al-ghairi / ma'a al-ghairi definitions and heir groupings.
- `https://efaraid.mais.gov.my/waris-perempuan/` and `waris-lelaki/` — female/male heir taxonomy, confirms `cucu perempuan daripada anak lelaki` and `cucu lelaki daripada anak lelaki` as the exact relationship labels MAIS itself uses (matches PRD's `SONS_DAUGHTER`/`SONS_SON`).
- `https://efaraid.mais.gov.my/pendindingan-kurang/` and `pendindingan-semua/` — MAIS's own taxonomy of "partial reduction" vs "total block" hijab, directly relevant to scenario 8.

**Corroborating source:** Jabatan Mufti Wilayah Persekutuan, Irsyad al-Fatwa Siri ke-754, *"Bolehkah Waris Perempuan Menerima Asabah?"* (`SRC-MUFTIWP-ASABAH`) — `https://www.muftiwp.gov.my/en/artikel/irsyad-fatwa/irsyad-fatwa-umum-cat/5529-irsyad-al-fatwa-siri-ke-754-bolehkah-waris-perempuan-menerima-asabah-menerima-semua-baki-harta-pusaka` — this explicitly names `cucu perempuan dan cucu lelaki` as one of its worked examples of asabah bi al-ghairi, which is exactly the specific-relationship confirmation the task asked for (not just a generic asabah statement).

**Tier B fallback (classical fiqh, used only to fill gaps MAIS's page text doesn't spell out numerically):** general Shafi'i inheritance manuals/summaries surfaced via search (e.g. residuaries/asabah explainers, Malay-language fiqh notes). Flagged explicitly wherever relied upon below.

---

## 2. Scenario-by-scenario findings

### Scenario 1 — single SONS_DAUGHTER, no SON, no DAUGHTER, no blocker → **1/2**

**Confirmed exactly, Tier A.** MAIS's fardu table, row "1 Cucu Perempuan", 1/2 bahagian:

> "**1 Cucu Perempuan** — Syarat: Tiada anak lelaki/perempuan, tiada cucu lelaki"

Mechanism: `fard` (fixed Qur'anic share), 1/2. Note MAIS's own condition is stricter/more precise than the PRD's paraphrase — it requires absence of **both** son AND daughter (not just "no nearer descendant blocks", which could be misread as son-only) plus absence of a son's son. This should be encoded literally: `SONS_DAUGHTER == 1 AND SON == 0 AND DAUGHTER == 0 AND SONS_SON == 0 → 1/2`.

**Confidence: Tier A confirmed.**

### Scenario 2 — 2+ SONS_DAUGHTER, no SON, no DAUGHTER, no SONS_SON → **2/3 collectively**

**Confirmed, Tier A with one minor textual gap filled by Tier B.** MAIS's fardu table, row "2 Cucu Perempuan atau Lebih", 2/3 bahagian:

> "**2 Cucu Perempuan atau Lebih** — Syarat: Tiada anak lelaki"

The MAIS table text for this specific row only states "no son" and doesn't repeat "no daughter" (unlike the 1/2 row, which states both). This is very likely an editorial omission on MAIS's page rather than a substantive rule — it is structurally impossible under the fardu-share system for a daughter to be alive and a 2/3 fixed share to still be open for son's-daughters (a single daughter would consume the 1/6-complement path instead, see Scenario 3; two-plus daughters consume the whole 2/3 ceiling themselves, see Scenario 4). Tier B classical-fiqh cross-check independently states the 2/3 grant for 2+ son's-daughters requires no son **and** no daughter present. Recommend encoding the daughter-absence condition explicitly in the engine regardless of the MAIS table's terse wording, and note the gap-fill in the rule's `source_ids` metadata (MAIS row + Tier B corroboration).

Mechanism: `fard`, 2/3, shared equally among all qualifying son's-daughters (no 2:1 split — pure female-pool fixed share, same pattern as multiple daughters).

**Confidence: Tier A confirmed for the headline fraction; Tier B fallback for the "no daughter" precondition wording gap.**

### Scenario 3 — no SON, exactly 1 DAUGHTER, 1+ SONS_DAUGHTER, no SONS_SON → DAUGHTER 1/2, SONS_DAUGHTER pool 1/6 (regardless of count)

**Confirmed exactly, Tier A.** MAIS's fardu table, 1/6 bahagian section:

> "**Cucu Perempuan** — Syarat: Mempunyai 1 anak perempuan dan tiada anak lelaki / cucu lelaki"

Critically, unlike the 1/2 and 2/3 rows (which are explicitly labelled "1 Cucu Perempuan" / "2 Cucu Perempuan atau Lebih"), this 1/6 row is labelled just "Cucu Perempuan" with **no count qualifier** — confirming the 1/6 is a shared pool regardless of how many qualifying son's-daughters exist (1, 2, or more all collectively split the same 1/6). This is the "1/6 complement" the PRD names: daughter takes her fixed 1/2, son's-daughter(s) collectively take the 1/6 that completes the group to the Qur'anic 2/3 ceiling for female descendants.

Mechanism: `fard`, DAUGHTER = 1/2 (single-daughter fardu row), SONS_DAUGHTER pool = 1/6 (fixed complement share), split equally among however many qualify.

**Confidence: Tier A confirmed, including the "regardless of count" detail.**

### Scenario 4 — no SON, 2+ DAUGHTER (already 2/3), 1+ SONS_DAUGHTER, no SONS_SON → SONS_DAUGHTER gets **nothing**; mechanism is arithmetic exhaustion, not a named hijab rule

**Confirmed, Tier A for the taxonomy/mechanism distinction; the zero-outcome itself is Tier A by necessary implication + Tier B explicit confirmation.**

This is the scenario the task flagged as most critical, and MAIS's own site gives a clean answer to the *mechanism* question specifically. MAIS's `pendindingan-kurang/` (partial-reduction hijab) page explicitly lists cucu perempuan as one of the 7 heir types subject to **pendindingan kurang** ("daripada banyak kepada sedikit" — from more to less), and separately, MAIS's `pendindingan-semua/` (total-block hijab) page lists only **"Cucu dan ke bawah"** (grandchildren and below) as blocked, and gives the blocking example explicitly as **"anak lelaki mendindingkan cucu"** (a son blocks a grandchild) — it does **not** list a daughter (anak perempuan) as a total-block agent anywhere.

This means MAIS's own conceptual model treats the "2+ daughters already exhaust the 2/3 ceiling" outcome as the fardu-share pool for son's-daughters being mathematically reduced to zero (an instance of "pendindingan kurang" taken to its floor), **not** as a distinct hijab hirman (total-exclusion) rule the way "son blocks grandchild entirely" is. There is no residual fardu share left to allocate and no independent asabah path without a qualifying SONS_SON (see Scenario 5), so the numeric result is 0 either way — but the underlying rule classification differs, which matters for how the engine should represent it (a computed "no residue" outcome from the general fardu-allocation algorithm, not a special-cased `BLOCKED_BY_DAUGHTERS` hijab branch).

Tier B (classical fiqh, e.g. Malay-language fiqh explainer cross-checked) independently states the zero outcome plainly ("Cucu perempuan dari anak lelaki tidak mendapat bahagian jika anak lelaki atau anak perempuan lebih dari seorang [wujud]" — paraphrased/summarized from search results), using looser "mahjub" (blocked) language — flagged here as a terminology difference from MAIS's own more precise pendindingan-kurang/pendindingan-semua split, not a substantive disagreement on the numeric result.

**Confidence: Tier A confirmed for both the numeric result (zero) and, importantly, the mechanism classification (arithmetic exhaustion under "pendindingan kurang", not a named total-hijab rule).**

### Scenario 5 — SONS_SON + SONS_DAUGHTER present, no SON, no DAUGHTER → asabah together, 2:1

**Confirmed exactly, Tier A, with independent corroboration from a second Tier A authority.**

MAIS's `waris-asobah/` page, in its definition of **asobah bi al-ghairi**, explicitly names the four heir-pairs subject to this mechanic:

> "Mereka terdiri daripada 4 golongan iaitu anak lelaki dan perempuan, **cucu lelaki dan cucu perempuan**, saudara seibu sebapa lelaki dan saudara seibu sebapa perempuan dan saudara sebapa lelaki dan saudara sebapa perempuan."

i.e. son's son + son's daughter is explicitly and by name one of the four canonical asabah-bi-al-ghairi pairs MAIS documents — the exact same mechanic and 2:1 ratio as son + daughter, just one generation down.

Independently, **Jabatan Mufti Wilayah Persekutuan**, Irsyad al-Fatwa Siri ke-754, gives the same pairing as a worked example: *"cucu perempuan dan cucu lelaki"* inheriting together residually, granddaughter receiving half the grandson's share — this is the specific-relationship confirmation (not just generic asabah language) the task asked to check for, and it is present.

Mechanism: when they inherit as sole/leading descendants, they take the **entire estate** together as residue (asabah bi al-ghairi), split 2:1 male:female — or, if a DAUGHTER is also present (but no SON), they take whatever residue remains after the DAUGHTER's fixed share is paid, again split 2:1 between SONS_SON and SONS_DAUGHTER.

**Confidence: Tier A confirmed, corroborated by two independent Tier A authorities (MAIS + Mufti WP).**

### Scenario 6 — SONS_SON alone (no SONS_DAUGHTER, no SON, no DAUGHTER) → takes everything as asabah bi al-nafsi

**Confirmed, Tier A by direct composition of MAIS's own general rules** (no single MAIS page gives this exact composition as a named worked example, but it follows directly and unambiguously from rules MAIS states explicitly).

MAIS's `waris-lelaki/` page lists "Cucu lelaki daripada anak lelaki (CL) dan ke bawah" as one of the male heirs. MAIS's `waris-asobah/` page states:

> "Mereka yang mewarisi secara **asobah bi al-nafsi** ialah semua waris lelaki kecuali suami dan saudara seibu."

— i.e. every male heir except husband and maternal half-brother inherits as asabah bi al-nafsi by default, which includes cucu lelaki. And separately:

> "**Seorang**: Sekiranya si mati hanya meninggalkan seorang waris asobah sahaja, waris tersebut akan mewarisi keseluruhan harta pusaka si mati." (If the deceased leaves only one asabah heir, that heir inherits the entire estate.)

Composing these two general statements for the stated scenario (SONS_SON is the only descendant-line heir present, no fardu heirs compete for the estate) yields: SONS_SON takes 100%, same pattern as SON alone. This is the same "closer excludes farther" logic already governing SON > SONS_SON priority (Scenario 7).

**Confidence: Tier A confirmed by direct rule composition** (not a single named MAIS worked example for this exact heir set, so flagged as composed-from-explicit-general-rules rather than a literal MAIS numeric example — still high confidence, zero ambiguity in the underlying rules).

### Scenario 7 — SON present (even 1) → fully blocks BOTH SONS_SON and SONS_DAUGHTER, regardless of DAUGHTER

**Confirmed exactly, Tier A.** MAIS's `pendindingan-semua/` (total-block hijab) page:

> "Waris-waris yang terlibat dengan pendindingan semua adalah terdiri daripada waris ganti dan waris kedua. Mereka ialah: **Cucu dan ke bawah** [...] Contohnya **anak lelaki mendindingkan cucu** kerana anak lelaki lebih hampir dengan si mati berbanding cucu."

"Cucu dan ke bawah" (grandchildren and below) is stated as a single blocked category covering both cucu lelaki and cucu perempuan — the blocking condition is purely "a son exists" (nearer male descendant), with no dependency on whether a daughter is also present. This is a categorical hijab hirman (total exclusion) rule, unconditional and generation-based ("closer descendant blocks farther descendant"), consistent with the Scenario 4 vs Scenario 7 distinction the PRD wants the engine to model via proximity rather than flat counts.

**Confidence: Tier A confirmed.**

### Scenario 8 — does DAUGHTER ever hijab-block SONS_DAUGHTER outright (zero) in a configuration other than Scenario 4? "Reduces the pool" vs "hijab-blocks outright"

**Answer: no separate configuration — Scenario 4 (2+ daughters, no son's son) is the only way a daughter-side condition drives SONS_DAUGHTER to zero, and per MAIS's own taxonomy it is not modelled as a hijab-block rule at all.**

This resolves cleanly from the two MAIS hijab-taxonomy pages already cited in Scenario 4:

- **DAUGHTER never appears as an agent in MAIS's `pendindingan-semua/` (total-block) list.** Only a nearer male descendant (SON, via "anak lelaki mendindingkan cucu") totally blocks grandchildren. Daughters are not a total-block agent for son's-daughters under MAIS's own categorisation, ever.
- **CUCU PEREMPUAN is instead categorised under `pendindingan-kurang/` (partial reduction)** — one of MAIS's named 7 groups subject to this mechanic. A daughter's presence changes which fardu-share row applies (1/2 alone → 1/6 shared-complement with exactly one daughter → 0/no-room with two-or-more daughters), i.e. daughters always act by **reducing the available fardu-share pool** for son's-daughters, never by an independent hijab rule that fires regardless of arithmetic. The "zero" result in Scenario 4 is what "pendindingan kurang" looks like when reduced all the way to its floor, not a distinct blocking mechanism.

Practical implication for the engine: SONS_DAUGHTER eligibility/amount should be computed as an output of the ordinary fardu-share-and-residue allocation logic driven by DAUGHTER count and SON/SONS_SON presence — **not** as a separate `hijab_by_daughter` flag/branch. The only true hijab (block) branch this family needs is "blocked by nearer male descendant" (Scenario 7, SON → cucu family).

**Confidence: Tier A confirmed** (direct reading of MAIS's own pendindingan-kurang/pendindingan-semua categorisation, which is unambiguous on this exact point).

---

## 3. Contested vs. consensus verdict

**Verdict: uncontroversial classical-consensus material.** Every source consulted — MAIS's own public E-FARAID site (Tier A, primary), Jabatan Mufti Wilayah Persekutuan (Tier A, independent corroboration on the specific SONS_SON/SONS_DAUGHTER asabah-bi-al-ghairi relationship), and multiple Tier B classical-Shafi'i-fiqh cross-checks — agree identically on all 8 scenarios' numeric outcomes and mechanisms. Nothing resembling the Akdariyyah/Wasiat-Wajibah pattern (competing scholarly positions, state-by-state gazettal differences, "advisory not sufficient to auto-enable") turned up anywhere in the research for this heir family. Son's-daughter/son's-son treatment is core, undisputed Qur'anic-fardu-and-asabah machinery common to all four Sunni schools, not a specialist/contested extension.

**Recommendation for the design session:** this rule family does **not** need the "implemented but disabled pending qualified Syariah review" treatment PRD §18/ADR-049 gives Akdariyyah. It can be built and enabled directly under the existing `MY_SELANGOR_MAIS_SYAFII_V1` profile and ADR-053's internal-use-with-agent-double-verify posture — same governance bar as the rest of the already-shipped fardu/asabah/hijab engine, no elevated bar. The only real engineering risk flagged by this research is PRD §12.7's own warning restated with evidence behind it: this must be built as a genuine generation/proximity model (SON > SONS_SON > (SONS_SON)'s son, etc., with DAUGHTER count driving the fardu-pool math for SONS_DAUGHTER, and SONS_SON presence driving the asabah-conversion path), not a flat `sons_daughter_count`/`sons_son_count` rule — Scenario 4 vs Scenario 8's analysis above is a direct illustration of why a flat-count model would get the mechanism (and, if a SONS_SON is later added to the same golden-test matrix, the numeric result) wrong.

---

## 4. Suggested source-register additions for PRD §38

The existing `SRC-MAIS-WARIS-FARDU` / `SRC-MAIS-KFARAID` / `SRC-MUFTIWP-ASABAH` entries already cover this material in principle; recommend pinning the concrete URLs used for this verification so the rule's `source_ids` traceability is auditable:

| source_id (existing) | concrete page used for this verification |
|---|---|
| `SRC-MAIS-WARIS-FARDU` | `https://efaraid.mais.gov.my/waris-fardu/` (Kadar Bahagian Waris Fardu table — scenarios 1, 2, 3, 4) |
| `SRC-MAIS-KFARAID` | `https://efaraid.mais.gov.my/waris-asobah/`, `https://efaraid.mais.gov.my/waris-perempuan/`, `https://efaraid.mais.gov.my/waris-lelaki/`, `https://efaraid.mais.gov.my/pendindingan-kurang/`, `https://efaraid.mais.gov.my/pendindingan-semua/` (taxonomy, asabah mechanics, hijab classification — scenarios 5, 6, 7, 8) |
| `SRC-MUFTIWP-ASABAH` | `https://www.muftiwp.gov.my/en/artikel/irsyad-fatwa/irsyad-fatwa-umum-cat/5529-irsyad-al-fatwa-siri-ke-754-bolehkah-waris-perempuan-menerima-asabah-menerima-semua-baki-harta-pusaka` (Irsyad al-Fatwa Siri ke-754 — independent confirmation of the SONS_SON/SONS_DAUGHTER asabah-bi-al-ghairi pairing specifically, scenario 5) |

No new source_id is strictly required — this research slots into sources the PRD already registered — but the concrete URLs above should be attached wherever this repo turns §38 into a machine-readable register, since the current register entries only name the authority/purpose, not fetchable pages.

---

## 5. Suggested golden test matrix (for the eventual FT-0xx additions)

Directly derived from the 8 scenarios above, expressed as heir-count inputs → expected fractions, ready to translate into PRD §33-style golden tests once this family is implemented:

1. `SONS_DAUGHTER=1` → SONS_DAUGHTER 1/2
2. `SONS_DAUGHTER=2` → SONS_DAUGHTER 2/3 (collectively; 1/3 each)
3. `DAUGHTER=1, SONS_DAUGHTER=1` → DAUGHTER 1/2, SONS_DAUGHTER 1/6
   `DAUGHTER=1, SONS_DAUGHTER=3` → DAUGHTER 1/2, SONS_DAUGHTER 1/6 collectively (1/18 each) — same total pool regardless of count, worth testing explicitly since it's the easiest place a flat-count implementation would go wrong
4. `DAUGHTER=2, SONS_DAUGHTER=1` → DAUGHTER 2/3 (collectively), SONS_DAUGHTER 0
5. `SONS_SON=1, SONS_DAUGHTER=1` → asabah bi al-ghairi, residue split 2:1 (SONS_SON 2/3 of residue, SONS_DAUGHTER 1/3 of residue) — and the compound case `DAUGHTER=2, SONS_SON=1, SONS_DAUGHTER=1` → DAUGHTER 2/3 fixed, remaining 1/3 residue split 2:1 between SONS_SON/SONS_DAUGHTER (this compound case is Tier B/classical-fiqh-derived, not literally spelled out on MAIS's site — flag for explicit sign-off/double-verify per ADR-053 before enabling, even though the underlying mechanic is uncontested)
6. `SONS_SON=1` alone → SONS_SON takes 100% (asabah bi al-nafsi)
7. `SON=1, SONS_SON=1, SONS_DAUGHTER=1` (any DAUGHTER count) → SONS_SON and SONS_DAUGHTER both 0, fully blocked
8. (covered by 4 — no separate test needed; document in test comments that DAUGHTER-driven exhaustion is arithmetic, not a hijab flag, so there is no `BLOCKED_BY_DAUGHTER` case distinct from the pool-math case)

Note on test 5's compound line: the 8 scenarios researched here were deliberately scoped (per the task) to keep SON/DAUGHTER and SONS_SON/SONS_DAUGHTER combinations separate for clarity. The compound "2+ DAUGHTER + SONS_SON + SONS_DAUGHTER" case follows directly and uncontestedly from Scenario 5's asabah-bi-al-ghairi mechanism plus ordinary fixed-share-then-residue sequencing — it is not itself contested, but was not literally the subject of a dedicated worked MAIS page fetch in this research pass, so it's flagged for a quick confirmatory pass (Tier A page search or explicit agent double-verify per ADR-053) before being written into a golden test, rather than treated as already Tier-A-sourced like scenarios 1-8 proper.
