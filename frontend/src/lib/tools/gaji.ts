export function calculateGaji(input: { pendapatan: number; potongan: number; tambahan: number }) {
  const bersih = input.pendapatan - (input.potongan + input.tambahan);
  const pct = input.pendapatan > 0 ? (bersih / input.pendapatan) * 100 : 0;
  const status =
    input.pendapatan === 0
      ? ({ label: "Menunggu Input", color: "light" } as const)
      : pct >= 40
        ? ({ label: "Layak", color: "success" } as const)
        : ({ label: "Tak Layak", color: "error" } as const);

  return { bersih, pct, status };
}
