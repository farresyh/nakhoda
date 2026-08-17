# Faraid research: full-tier + paternal-tier sibling coexistence (no paternal grandfather)

**Scope:** live verification against the official MAIS Selangor K-Faraid calculator for `backend/app/Faraid/Domain/FaraidEngine.php`'s `hasSiblingTierConflict()` guard (around line 864-870) — currently returns `UNSUPPORTED_CASE` whenever FULL_BROTHER/FULL_SISTER and PATERNAL_BROTHER/PATERNAL_SISTER coexist in the same case AND no paternal grandfather is present (the grandfather-present variant, Mu'adah, is a separate already-solved branch — not this gap). Unverified engine scope-cut since an early session ("genuinely intricate priority interaction the session chose not to model this slice"), no golden number existed until now.

**Date:** 2026-08-17 (same session as `faraid-efaraid-comparison.md`, follow-up per grilling round Q7/Q8)
**Method:** same as the earlier research today — live entry into `https://efaraid.mais.gov.my/EFARAID/k-faraidmais.do` (Tier A source, same authority as our `SelangorMaisSyafiiV1` profile), verbatim capture of the "Pengiraan" tab result. **Data-gathering only — no engine/test code touched.**

`docs/PRD-faraid.md` §12.11/§12.12 names the general shape (full sister 1/2 alone, 2+ full sisters 2/3 collectively, "the verified 1/6 complement case with one full sister where applicable") but gives no worked numbers for the tier-interaction itself — that's what this pass fills in.

---

## 1. Full brother ×1 + Paternal brother ×1

**MAIS result:** Full brother (Saudara Seibu Sebapa Lelaki) = Asobah, 1/1 (takes 100%). Paternal brother (Saudara Sebapa Lelaki) = 0.

Paternal brother is **fully excluded**, not reduced — a full brother alone is a stronger male agnate of the same asabah class and simply occupies the entire asabah slot.

## 2. Full sister ×1 + Paternal sister ×1 (the "1/6 complement" case, PRD §12.12)

**MAIS result** (denominator 6): Full sister = 1/2 (3/6). Paternal sister = 1/6 (1/6). Baitulmal = 2/6 (residue, no asabah heir present to absorb it).

Confirms PRD §12.12's named case exactly: with no full brother present to pair with (so the full sister stays fard-only, not promoted to asabah), the paternal sister completes the female-sibling pool up to the classical 2/3 ceiling (1/2 + 1/6 = 2/3), and whatever's left over goes to Baitulmal since no asabah heir exists in this shape.

## 3. Full sister ×2 + Paternal sister ×1

**MAIS result** (denominator 3): 2 full sisters collectively 2/3 (1/3 each). Baitulmal = 1/3. Paternal sister = **GUGUR** (blocked, 0) — MAIS's own label, not just a bare zero.

Once 2+ full sisters already exhaust the full 2/3 ceiling by themselves, there's no "1/6 complement" room left — the paternal sister is entirely excluded, not given a fractional leftover.

## 4. Full sister ×1 + Paternal brother ×1

**MAIS result** (denominator 2): Full sister = 1/2 (fard). Paternal brother (Saudara Sebapa Lelaki) = Asobah, 1/2 (takes the entire residue).

The full sister here stays fard-only (no full brother to pair with, so she's never promoted to asabah). The paternal brother is **not** blocked by her — he's simply the next-in-line asabah heir (no full brother present to outrank him) and takes 100% of whatever's left, uncapped. This is the male-side mirror of case 2, but without the female-only 2/3-ceiling constraint that governs the paternal sister's share in case 2 — a paternal brother's asabah share isn't subject to that ceiling at all.

## 5. Full brother ×1 + Paternal sister ×1

**MAIS result** (denominator 1): Full brother = Asobah, 1/1. Paternal sister = 0 (blank Bahagian in MAIS's own table, not even a "GUGUR" label — she isn't in a fard-eligible position to begin with here).

Same mechanism as case 1 — full brother alone as sole asabah takes the whole estate, leaving nothing for any paternal-tier sibling regardless of sex.

## 6. Daughter ×1 + Full sister ×1 + Paternal sister ×1

**MAIS result** (denominator 2): Daughter = 1/2 (fard). Full sister = **Asobah MG** (Asabah Ma'al Ghairi), 1/2 (entire residue). Paternal sister = 0.

Matches PRD §12.11's flagged mechanic exactly — a lone full sister, in the presence of a qualifying female descendant (here, a daughter) and no full brother, is promoted from fard-only to Asabah Ma'al Ghairi and takes the **entire** residue herself (not shared with any paternal sister). Once she occupies that residue-taking role, the paternal sister is excluded the same way case 5's full brother excludes the paternal sister — full-tier occupying the asabah/residue slot always fully blocks paternal-tier, regardless of which mechanism (asabah bi al-nafsi, or asabah ma'al ghairi) put the full-tier heir there.

---

## 7. What this means for the engine — one clean rule, not six special cases

All six results collapse into a single generalizable principle, no branch-specific exceptions:

**A paternal-tier sibling only ever receives a share when the full-tier sibling(s) present are fard-only and have NOT exhausted their own ceiling.** In every other shape, paternal-tier is fully excluded (zero), because full-tier already occupies whatever role (asabah bi al-nafsi, asabah ma'al ghairi, or the female fardu 2/3 ceiling) would otherwise have been available to it:

- **Male paternal-tier (brother):** once eligible (no full brother present, i.e. cases 2/4 where only full sister(s) exist), a paternal brother is simply the ordinary next-in-line asabah heir and takes 100% of the residue — no special ceiling, no new formula. This is just the existing asabah-priority-chain logic (full brother > paternal brother) already in the engine, currently unreachable only because `hasSiblingTierConflict`'s guard blocks the whole case before that logic runs.
- **Female paternal-tier (sister):** subject to the same 2/3 collective ceiling that already governs DAUGHTER/SONS_DAUGHTER in this engine (`RULE_SONS_DAUGHTER_COMPLEMENT`/`RULE_SONS_DAUGHTER_EXHAUSTED`, `docs/progress.md`'s ADR-055/059 build) — full sister(s) are the "nearer tier" pool, paternal sister is the "further tier" pool sharing the identical 2/3 ceiling: gets the 1/6 complement if room remains (case 2), or is fully exhausted/`GUGUR` if the full-sister tier alone already reached 2/3 (case 3). **This is architecturally the same mechanic already built for cucu, not a new algorithm** — same shape as `sonsDaughterPoolExhausted()`, just applied to paternal sister instead of son's-daughter.
- Whenever a full-tier sibling is instead in an **asabah role** (sole full brother, or full sister promoted to Asabah Ma'al Ghairi by a qualifying female descendant) — the paternal-tier sibling gets 0 automatically, because the residue is already fully absorbed before paternal-tier's turn would come. This needs **no explicit block rule at all** — it falls out of ordinary residue-exhaustion, the same way any second-priority asabah candidate already gets 0 today when a stronger heir absorbs 100% of the residue first.

**Practical build implication:** `hasSiblingTierConflict()`'s guard can most likely be narrowed to only the one genuinely new piece — the full-sister/paternal-sister 2/3-ceiling-sharing math (mirroring `sonsDaughterPoolExhausted()`) — everything else (cases 1, 4, 5, 6) is arithmetic composition of asabah-priority logic the engine already has, just currently unreachable because the guard fires before it gets a chance to run.

**Not tested / left open:** shapes mixing full-tier and paternal-tier siblings of *both* sexes simultaneously in larger combinations (e.g. full brother + full sister + paternal brother + paternal sister all at once) — the six scenarios above isolate the pairwise interactions; a build session should hand-trace at least one denser combined shape against this same generalized rule before shipping, same discipline as the grandfather-gap work today.
