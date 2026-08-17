export function formatSen(sen: number | null): string | null {
  if (sen === null) return null;
  return `RM ${(sen / 100).toLocaleString("ms-MY", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
