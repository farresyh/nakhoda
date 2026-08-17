import { FaraidCaseHeirRow, FaraidHeirResult, FaraidHeirType, FaraidRational } from "@/lib/api";

// Quick-mode (ADR-049 #9) results are grouped by HeirType — e.g. 3 daughters
// share one combined `final_share`/`amount_sen` entry, since the engine has
// no per-individual concept outside named mode (ADR-060). All heirs of the
// same type always split their combined portion equally per classical fard
// rule, so dividing the grouped entry by headcount is exact, not a guess —
// this is display-only, the engine/API shape is untouched.
export type DisplayHeirEntry = {
  heir: FaraidHeirResult;
  indexLabel: string | null; // "#1", "#2", ... — null when there's only one of this type
};

function gcd(a: number, b: number): number {
  a = Math.abs(a);
  b = Math.abs(b);
  while (b !== 0) {
    [a, b] = [b, a % b];
  }
  return a || 1;
}

function divideShare(share: FaraidRational | null, count: number): FaraidRational | null {
  if (!share || count <= 1) return share;
  const denominator = share.denominator * count;
  const g = gcd(share.numerator, denominator);
  const numerator = share.numerator / g;
  const reducedDenominator = denominator / g;
  return {
    numerator,
    denominator: reducedDenominator,
    display: numerator === 0 ? "0" : `${numerator}/${reducedDenominator}`,
    percentage: share.percentage / count,
  };
}

/**
 * Clean (non-impediment) heir count per type, matching how
 * `CalculationInput`'s own constructor buckets quick-mode input (backend
 * `CalculationInput.php` — impediment-declared rows are summed separately
 * and never reach the engine's `heirCounts`, so they must not be counted
 * here either).
 */
function cleanCountsByType(caseHeirs: FaraidCaseHeirRow[] | undefined): Partial<Record<FaraidHeirType, number>> {
  const counts: Partial<Record<FaraidHeirType, number>> = {};
  for (const row of caseHeirs ?? []) {
    if (row.impediment_type !== null || row.person_name !== null) continue;
    counts[row.heir_type] = (counts[row.heir_type] ?? 0) + row.count;
  }
  return counts;
}

/**
 * Splits grouped quick-mode heir entries into one entry per individual for
 * display (list rows, family tree nodes). Named-mode results already have
 * one entry per person (ADR-060 #11, `heir.name` set) and pass through
 * unchanged. Only applies when the case is actually quick mode — named-mode
 * cases don't have a matching `caseHeirs` count to split against anyway.
 */
export function splitHeirsForDisplay(
  heirs: FaraidHeirResult[],
  caseHeirs: FaraidCaseHeirRow[] | undefined,
  mode: "quick" | "named" | undefined
): DisplayHeirEntry[] {
  if (mode !== "quick") {
    return heirs.map((heir) => ({ heir, indexLabel: null }));
  }

  const counts = cleanCountsByType(caseHeirs);
  const out: DisplayHeirEntry[] = [];

  for (const heir of heirs) {
    const total = heir.name === null ? counts[heir.heir_type] ?? 1 : 1;
    if (total <= 1) {
      out.push({ heir, indexLabel: null });
      continue;
    }
    for (let i = 1; i <= total; i++) {
      out.push({
        heir: {
          ...heir,
          final_share: divideShare(heir.final_share, total),
          original_share: divideShare(heir.original_share, total),
          amount_sen: heir.amount_sen !== null ? Math.round(heir.amount_sen / total) : null,
        },
        indexLabel: `#${i}`,
      });
    }
  }

  return out;
}
