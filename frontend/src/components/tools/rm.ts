// docs/adr.md ADR-046 #4 — shared "RM 1,234" formatter, matches every
// tslagroup.my calculator's own `fmt()` helper (Math.round + en-MY grouping).
export function formatRM(n: number): string {
  return "RM " + Math.round(Math.abs(n)).toLocaleString("en-MY");
}

// 2-decimal currency formatter for exact monthly premium breakdowns (e.g. Life First riders).
export function formatRM2(n: number): string {
  return "RM " + Math.abs(n).toLocaleString("en-MY", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
