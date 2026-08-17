# Faraid research: MAIS E-FARAID comparison for the 3 grandfather/cucu engine gaps

**Scope:** live comparison against the official MAIS Selangor K-Faraid calculator (`https://efaraid.mais.gov.my/EFARAID/k-faraidmais.do`) for the 3 unsupported/`REVIEW_REQUIRED` shapes identified this session in `backend/app/Faraid/Domain/FaraidEngine.php`:

1. `SONS_SON`/`SONS_DAUGHTER` (cucu) combined with paternal grandfather or a sibling (`hasSonsChildScopeConflict`) — currently `UNSUPPORTED_CASE`.
2. Paternal grandfather + sibling(s) + another fard heir present (PRD §15.3) — currently `REVIEW_REQUIRED` (`hasGrandfatherSiblingConflict`). **This is case 32's exact shape.**
3. Paternal grandfather + sibling(s) where a sister (full or paternal) is involved — currently `REVIEW_REQUIRED`, same guard as #2.

**Date:** 2026-08-17
**Method:** manually entered each heir shape into MAIS's live calculator (same authority our rule profile `SelangorMaisSyafiiV1` targets — Tier A source, same standing as `SRC-MAIS-KFARAID` already used in `docs/research/faraid-sons-daughter-verification.md`), screenshotted the "Pengiraan" tab result, recorded the verbatim fraction breakdown. **This is data-gathering only — no engine code or golden tests were touched.** Next step (separate session) is to grill this against PRD §15.3's own worked description, then build.

**Disclaimer on the source itself:** MAIS's own site states "Pengiraan faraid ini hanya sebagai tujuan pendidikan sahaja. Ia tidak sah digunakan dalam tuntutan harta pusaka dan perbicaraan di Mahkamah." — same caveat our own tool already carries. Treated as a strong reference (same authority as our rule profile), not as a legal source of truth.

---

## 1. Case 32's exact shape (gap #2, priority)

**Inputs:** Isteri (wife) ×1, Anak Perempuan (daughter) ×3, Datuk (paternal grandfather) ×1, Nenek — Ibu Kepada Ibu (maternal grandmother) ×1, Saudara Seibu Sebapa Lelaki (full brother) ×1. Estate RM500,000 (matches case 32's `net_estate_sen` = 50,000,000 sen).

**MAIS result** (verbatim, denominator 81 after 'Aul — see below):

| Heir | Bahagian | Share (/81) | RM |
|---|---|---|---|
| Isteri | 1/8 (nominal) | 9/81 | 555,555.56 |
| Nenek Ibu | 1/6 (nominal) | 12/81 | 740,740.74 |
| Anak Perempuan ×3 | 2/3 (nominal), ÷3 | 16/81 each (48/81 total) | 987,654.32 each |
| Datuk | 1/6 (nominal) | 12/81 | 740,740.74 |
| Saudara Seibu Sebapa Lelaki (full brother) | Asobah | 0 | 0.00 |

Sum = 9+12+48+12+0 = 81/81. Conserved exactly.

**Important mechanic MAIS's own page surfaced that our engine doesn't yet have a name for:** nominal fard shares here (Isteri 1/8 + Nenek 1/6 + Anak Perempuan 2/3 + Datuk 1/6, all as fixed shares) sum to 27/24 — **over 1**, so MAIS applies **'Aul** (proportional scaling, denominator 24→27) on top of the grandfather+sibling comparison, before splitting the 3 daughters' pool 3 ways (27→81). Our engine's `'Aul` logic (already built, general proportional scaling) would apply automatically once the grandfather branch decides Datuk's nominal share — this is not a new mechanic to build, just confirms the two features compose in the order: **decide Datuk's share first (fixed vs muqasamah), then run the existing 'Aul step on the resulting nominal set.**

**The rule MAIS's own sidebar text states verbatim** (page explanation for "Datuk bersama saudara SIB/SB"):

> "Jika terdapat bersama datuk dan saudara-saudara itu waris fardu yang lain, datuk mendapat mana yang lebih banyak antara **1/6, 1/3 baki atau Muqasamah**."

i.e. Datuk's share = **MAX(1/6 fixed, 1/3 of the residue-after-fard, muqasamah-share-of-the-residue-after-fard)**. In case 32, the other fard heirs (wife/daughters/grandmother) already consume the whole estate nominally (before 'Aul), so residue is 0 — 1/6 fixed is trivially the max, and the brother's muqasamah/asobah share is 0 (nothing left, and he doesn't even get a "1/3 baki" floor the way Datuk does — a plain sibling has no fixed-share fallback here). This matches our engine's existing `hasGrandfatherSiblingConflict` guard firing correctly on this shape — it just doesn't yet compute the MAX(...) formula.

---

## 2. Gap #2 continued — grandfather + brother + ONE other fard heir (not case 32's dense shape)

**Inputs:** Ibu (mother) ×1, Datuk ×1, Saudara Seibu Sebapa Lelaki (full brother) ×1. Estate RM500,000.

**MAIS result:**

| Heir | Bahagian | RM |
|---|---|---|
| Ibu | 1/3 | 1,666,666.67 |
| Datuk | Muqasamah = 1/3 | 1,666,666.67 |
| Saudara Seibu Sebapa Lelaki | Muqasamah = 1/3 | 1,666,666.67 |

Here the "other fard heir" (mother, 1 sibling present so she keeps 1/3, not reduced to 1/6 — that reduction needs 2+ siblings) leaves a 2/3 residue. Datuk+brother pool as equal 2-unit muqasamah → 1/3 each of the whole estate. This confirms the MAX(1/6, 1/3-of-residue, muqasamah) formula picks **muqasamah** here (1/3 muqasamah > 2/9 which is 1/3-of-residue > 1/6 fixed) — the opposite branch from case 32, same formula.

---

## 3. Gap #3 — sister involved

### 3a. Grandfather + full sister alone (no brother, no other fard heir)

**Inputs:** Datuk ×1, Saudara Seibu Sebapa Perempuan (full sister) ×1.

**MAIS result:** Datuk = Muqasamah 2/3, Saudara Seibu Sebapa Perempuan = Muqasamah 1/3.

MAIS's own explanation: "Sekiranya datuk mewarisi bersama SIBP atau SBP, datuk mengasobahkan mereka mengikut kaedah **Asobah Bi al-Ghairi**" — i.e. the sister isn't pooled as an equal unit; she's asabah'd *by* the grandfather at the normal 2:1 male:female ratio (grandfather = 2 units, sister = 1 unit → 2/3 : 1/3).

### 3b. Grandfather + full brother + full sister together

**Inputs:** Datuk ×1, Saudara Seibu Sebapa Lelaki ×1, Saudara Seibu Sebapa Perempuan ×1.

**MAIS result:** Datuk = 2/5, Saudara Seibu Sebapa Lelaki = 2/5, Saudara Seibu Sebapa Perempuan = 1/5.

**This is the key finding for gap #3.** Unit model: Datuk = 2 units (counted as a brother), full brother = 2 units, full sister = 1 unit → 5 units total → 2/5, 2/5, 1/5. Our engine's currently-built muqasamah pool (`buildGrandfatherMuqasamahResult`, PRD §15.2) only pools full/paternal **brothers** as equal-weight members alongside the grandfather — it has no sister-weighting logic at all, which is exactly why any sister presence routes to `REVIEW_REQUIRED` today. The fix is not a new algorithm, just **widening the existing pool to admit sisters at half the weight of a brother/grandfather** (2:1 asabah ratio applied inside the muqasamah pool itself, not as a separate step).

---

## 4. Gap #1 — cucu (SONS_SON/SONS_DAUGHTER) combined with grandfather/sibling

### 4a. Son's daughter + grandfather only (no father, no other descendant, no sibling)

**Inputs:** Datuk ×1, Anak Perempuan kepada Anak Lelaki — Cucu Perempuan (son's daughter) ×1.

**MAIS result:** Cucu Perempuan = 1/2 (fard, same fixed share as a lone real daughter), Datuk = "1/6 + Asobah" = 1/2 total (1/6 fixed + 1/3 residue as asobah).

**Finding:** this shape needs **no new interaction logic** — it's the exact same ascendant-male formula our engine already runs for grandfather+real-daughter (`resolveAscendantMale`, reused from father's formula per `docs/progress.md`'s own note). MAIS treats a lone son's-daughter exactly like a lone daughter for this purpose. The only reason this currently fails is `hasSonsChildScopeConflict`'s blanket guard, not a genuine missing formula.

### 4b. Son's son + grandfather + full brother

**Inputs:** Datuk ×1, Anak Lelaki kepada Anak Lelaki — Cucu Lelaki (son's son) ×1, Saudara Seibu Sebapa Lelaki (full brother) ×1.

**MAIS result:** Datuk = 1/6 (fixed only), Cucu Lelaki = 5/6 (Asobah), **Saudara Seibu Sebapa Lelaki = 0** (fully blocked).

**Finding:** confirms exactly what `docs/progress.md` already flagged as a known ripple-effect risk from the earlier cucu Slice 1 build — "HijabResolver's sibling-block only checked `sonCount` not `sonsSonCount`". A son's son (male descendant) blocks full/paternal siblings **completely**, same hijab rule as a real son. Once that hijab fires, the sibling drops to 0 *before* any grandfather-muqasamah question even arises — Datuk just gets the plain 1/6-fixed-ascendant-male share (no residue left once cucu lelaki takes the rest as asobah). So this specific combination doesn't need the muqasamah engine extended at all; it needs `HijabResolver`'s existing full/paternal-sibling-blocked-by-son rule to also check `sonsSonCount`.

---

## 5. What this means for each gap, in one line each

- **Gap #2** (grandfather+sibling+other fard heir, incl. case 32): real formula is `Datuk = MAX(1/6 fixed, 1/3 × residue-after-fard, muqasamah-share × residue-after-fard)`, computed **before** the existing 'Aul step runs on the resulting nominal set. Two data points (case 32's dense shape → 1/6 wins; mother-only shape → muqasamah wins) confirm the MAX(...) selection logic, not just one branch.
- **Gap #3** (sister-involving grandfather+sibling): not a separate algorithm — widen the existing muqasamah pool to admit full/paternal sisters at half a brother's weight (Asobah Bi al-Ghairi, 2:1), same pool used for gap #2's residue-share term.
- **Gap #1** (cucu+grandfather/sibling): the grandfather-only sub-case is a trivial reuse of the existing ascendant-male formula (no new logic). The sibling sub-case is a `HijabResolver` gap (son's son should block siblings like a real son does), not a muqasamah-engine gap — once fixed, the sibling conflict frequently resolves to 0 before muqasamah is even reached.

**Update (same session, Q4 follow-up below): all three "not yet tested" combos below WERE successfully verified live on MAIS** — the site is a general free-entry form, not limited to preset shapes, so retrying them (rather than assuming they're unverifiable) paid off. See §6.

---

## 6. Q4 follow-up — testing the previously-untested combos

Founder asked (grilling round 1, Q4): are these 3 combos actually unverifiable on MAIS, or just not tried yet? Retried live — all three gave clean, internally-consistent numbers (shares sum exactly to the estate in every case). None hit a site error or limitation.

### 6a. Mu'adah + another fard heir present (Datuk + full brother + paternal brother + Ibu)

**Inputs:** Datuk ×1, Saudara Seibu Sebapa Lelaki (full brother) ×1, Saudara Sebapa Lelaki (paternal brother) ×1, Ibu ×1.

**MAIS result** (denominator 18):

| Heir | Bahagian | Share (/18) |
|---|---|---|
| Ibu | 1/6 | 3 |
| Datuk | Muqasamah | 5 |
| Saudara Seibu Sebapa Lelaki (full brother) | Muqasamah → Asobah | 10 |
| Saudara Sebapa Lelaki (paternal brother) | GUGUR (blocked) | 0 |

Sum = 3+5+10+0 = 18/18. Conserved.

**Mechanism, worked out from the numbers:** Ibu's 1/6 (not 1/3) confirms she's evaluated against the *raw* sibling count (2, before Mu'adah's own final-priority block) — consistent with the "raw vs post-hijab sibling count" distinction our engine already models elsewhere (`docs/progress.md`'s FT-020 note). Residue after Ibu = 5/6. Muqasamah pool for Mu'adah temporarily counts grandfather + full brother + paternal brother as 3 equal units (paternal counted "as if full" per PRD §15.5/§15.6) → each unit = (5/6)/3 = 5/18, which also happens to equal 1/3-of-residue (5/6 × 1/3 = 5/18) — so MAX(1/6 fixed=3/18, 1/3-residue=5/18, muqasamah=5/18) picks 5/18 for Datuk (muqasamah and 1/3-residue tie here). Remaining residue (5/6 − 5/18 = 10/18) then goes entirely to the full brother as asobah under Mu'adah's final-priority step (already-built mechanic — paternal brother blocked by the stronger full-tier sibling once real distribution happens), same as our existing no-other-fard-heir Mu'adah case.

**What this means:** Mu'adah + another fard heir is **not a 4th untested shape** — it's the direct composition of two things we already have verified numbers for separately (§15.3's MAX formula from §1/§2 above, and Mu'adah's temporarily-count-then-block mechanic from the existing build). No separate algorithm needed, just don't scope-cut it.

### 6b. Cucu (son's daughter) + grandfather + another fard heir, no sibling (Datuk + Cucu Perempuan + Isteri)

**Inputs:** Datuk ×1, Anak Perempuan kepada Anak Lelaki (Cucu Perempuan / son's daughter) ×1, Isteri ×1.

**MAIS result** (denominator 24):

| Heir | Bahagian | Share (/24) |
|---|---|---|
| Isteri | 1/8 | 3 |
| Cucu Perempuan | 1/2 | 12 |
| Datuk | 1/6 + Asobah | 9 |

Sum = 3+12+9 = 24/24. Conserved.

**Finding:** identical mechanism to §4a above (grandfather+lone-cucu, no other heir) — Datuk's 1/6-fixed-plus-residue-asabah is exactly `resolveAscendantMale`'s existing female-descendant-only branch, unaffected by the extra fard heir (wife) also being present. Confirms this sub-case needs **zero new logic** even in the 3-heir-type form, not just the 2-heir-type form tested earlier.

### 6c. Full stack: cucu (son's son) + grandfather + sibling + another fard heir (Datuk + Cucu Lelaki + full brother + Ibu)

**Inputs:** Datuk ×1, Anak Lelaki kepada Anak Lelaki (Cucu Lelaki / son's son) ×1, Saudara Seibu Sebapa Lelaki (full brother) ×1, Ibu ×1.

**MAIS result** (denominator 6):

| Heir | Bahagian | Share (/6) |
|---|---|---|
| Ibu | 1/6 | 1 |
| Datuk | 1/6 | 1 |
| Cucu Lelaki | Asobah | 4 |
| Saudara Seibu Sebapa Lelaki (full brother) | — | 0 |

Sum = 1+1+4+0 = 6/6. Conserved. The full brother isn't even given a "Bahagian" label in MAIS's own table (blank, then 0 in the RM breakdown) — fully hijab'd, never reaches muqasamah at all.

**Finding:** this confirms §4b's prediction exactly — a son's son blocks full/paternal siblings completely (same hijab rule as a real son), which fires *before* any grandfather-muqasamah question is even reached. Once the sibling is blocked, Datuk falls back to the plain male-descendant-present ascendant formula (1/6 fixed only — `resolveAscendantMale`'s male-descendant branch, since the cucu lelaki is a "male descendant"), and the cucu takes the rest as asobah. **No muqasamah-engine extension needed for this shape at all** — it's entirely resolved by the HijabResolver/FardResolver `sonCount`→`sonsSonCount` extension already agreed in Q5.

### 6d. Revised answer to Q4

All three combos are real, verifiable, and — per the mechanism analysis above — **don't require any new algorithm beyond what's already scoped in Q1/Q2/Q3/Q5**: 6a is §15.3's MAX formula composed with the existing Mu'adah mechanic, 6b is the existing ascendant-male fard formula (no grandfather-share decision even needed since no sibling competes), 6c is entirely a HijabResolver-extension outcome. **Recommend building all three into this session's scope** rather than scope-cutting — the earlier Q4 recommendation (guard/defer) is superseded by this finding. No genuinely open "3-way stack" risk remains; what looked like 3 more unverified special cases turns out to be arithmetic composition of the pieces already on the table.
