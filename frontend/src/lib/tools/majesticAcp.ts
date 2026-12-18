/** FWD Majestic brochure, page 5. This is a conditional ACP schedule, not Majestic+. */
export const MAJESTIC_ACP_VERSION = "fwd-majestic-brochure-p5-2026-12-17";
export const MAJESTIC_BROCHURE = "https://www.fwd.com.my/files/v3/assets/bltca8cd6b067df6d1c/blt28eeb422b084589b/67779d584667377b74aa8cb7/FWD_Majestic_FINAL.pdf?branch=capricorn#page=5";
export const MAJESTIC_TERMS = {
  "5pay20": { label: "5 Pay 20", years: 20, payYears: 5, acpPercent: [5, 10, 15, 20] },
  "10pay25": { label: "10 Pay 25", years: 25, payYears: 10, acpPercent: [10, 15, 25, 35, 45] },
  "20pay30": { label: "20 Pay 30", years: 30, payYears: 20, acpPercent: [20, 25, 35, 45, 55, 65] },
} as const;

type MajesticPlanId = keyof typeof MAJESTIC_TERMS;
const MAX_ANNUAL_BASE_SEN = 100_000_000; // Input bound, not an insurer eligibility rule.
const ANNUAL_MULTIPLIER = { annual: 1, monthly: 12 } as const;
export type MajesticBaseFrequency = keyof typeof ANNUAL_MULTIPLIER;

export function majesticBaseInputLimit(frequency: MajesticBaseFrequency) {
  return Math.floor(MAX_ANNUAL_BASE_SEN / ANNUAL_MULTIPLIER[frequency]) / 100;
}

function parsePositiveAmountSen(input: string) {
  const match = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(input.trim());
  if (!match) return null;
  const sen = Number(match[1]) * 100 + Number((match[2] ?? "").padEnd(2, "0"));
  return sen > 0 ? sen : null;
}

// One unit is 1/100 sen. The sum across all years stays below Number.MAX_SAFE_INTEGER.
// Retain fractions while adding; round to the nearest sen for display only.
const displayRM = (units: number) => Math.floor((units + 50) / 100) / 100;

export function estimateMajesticAcp(planId: string, baseInput: string, frequency: MajesticBaseFrequency = "annual") {
  if (!Object.hasOwn(MAJESTIC_TERMS, planId)) return { error: "plan", result: null } as const;
  if (!Object.hasOwn(ANNUAL_MULTIPLIER, frequency)) return { error: "frequency", result: null } as const;
  const enteredSen = parsePositiveAmountSen(baseInput);
  if (enteredSen === null) return { error: "annualBase", result: null } as const;
  const base = enteredSen * ANNUAL_MULTIPLIER[frequency];
  if (base > MAX_ANNUAL_BASE_SEN) return { error: "annualBase", result: null } as const;

  const term = MAJESTIC_TERMS[planId as MajesticPlanId];
  let totalUnits = 0;
  const bands = [
    { from: 1, to: 1, percent: 0, annualRounded: 0 },
    ...term.acpPercent.map((percent, i) => {
      const from = i === 0 ? 2 : i * 5 + 1;
      const to = (i + 1) * 5;
      const units = base * percent;
      totalUnits += units * (to - from + 1);
      return { from, to, percent, annualRounded: displayRM(units) };
    }),
  ];

  return { error: null, result: {
    plan: term.label,
    years: term.years,
    payYears: term.payYears,
    frequency,
    enteredBase: enteredSen / 100,
    annualBase: base / 100,
    bands,
    totalRounded: displayRM(totalUnits),
  } } as const;
}
