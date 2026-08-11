// docs/adr.md ADR-046 #4 — shared "RM 1,234" formatter, matches every
// tslagroup.my calculator's own `fmt()` helper (Math.round + en-MY grouping).
export function formatRM(n: number): string {
  return "RM " + Math.round(Math.abs(n)).toLocaleString("en-MY");
}
