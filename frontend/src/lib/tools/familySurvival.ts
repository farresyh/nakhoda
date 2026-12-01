export type SurvivalLevel = "stable" | "critical" | "risky" | "moderate";

export function calculateFamilySurvival(input: {
  spouseIncome: number;
  living: number;
  school: number;
  otherExp: number;
  homeLoan: number;
  carLoan: number;
  ptptn: number;
  creditCard: number;
  personalLoan: number;
  otherDebt: number;
  savings: number;
  epf: number;
}) {
  const totalExp = input.living + input.school + input.otherExp;
  const totalDebts =
    input.homeLoan + input.carLoan + input.ptptn + input.creditCard + input.personalLoan + input.otherDebt;
  const totalSavings = input.savings + input.epf;
  const netSavings = totalSavings - totalDebts;
  const shortfall = Math.max(0, totalExp - input.spouseIncome);
  const months =
    shortfall > 0
      ? Math.max(0, Math.floor(netSavings / shortfall))
      : netSavings > 0
        ? 9999
        : 0;
  const years = Math.floor(months / 12);
  const remMonths = months % 12;

  const level: SurvivalLevel =
    months >= 9999 ? "stable" : months < 6 ? "critical" : months < 24 ? "risky" : "moderate";

  return {
    totalExp,
    totalDebts,
    totalSavings,
    netSavings,
    shortfall,
    months,
    years,
    remMonths,
    level,
  };
}
