export type HibahMaritalStatus = "single" | "married_5" | "married";

export function calculateHibah(input: {
  age: number;
  status: HibahMaritalStatus;
  monthlyIncome: number;
  homeLoan: number;
  carLoan: number;
  otherDebts: number;
  savings: number;
  existingCoverage: number;
}) {
  const isRetired = input.age >= 60;
  const baseYears = input.status === "single" ? 3 : input.status === "married_5" ? 5 : 10;
  const yearsToRetire = Math.max(0, 60 - input.age);
  const years = Math.min(baseYears, yearsToRetire);
  const capped = years < baseYears && !isRetired;

  const incomeBlock = input.monthlyIncome * 12 * years;
  const totalDebts = input.homeLoan + input.carLoan + input.otherDebts;
  const totalAssets = input.savings + input.existingCoverage;
  const hibah = Math.max(0, incomeBlock + totalDebts - totalAssets);

  return {
    isRetired,
    baseYears,
    years,
    capped,
    incomeBlock,
    totalDebts,
    totalAssets,
    hibah,
  };
}
