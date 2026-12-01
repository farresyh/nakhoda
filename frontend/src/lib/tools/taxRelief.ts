export type EmploymentStatus = "gov_pension" | "gov_kwsp_private";
export type ContributionFrequency = "monthly" | "annual";
export type TaxInputMode = "bracket" | "income";

export interface TaxBracket {
  range: string;
  rate: number;
  label: string;
  notes?: string;
}

export const TAX_BRACKETS: TaxBracket[] = [
  { range: "RM 0 – RM 5,000", rate: 0, label: "0% — Pendapatan Bawah RM 5,000 (Tiada Cukai)" },
  { range: "RM 5,001 – RM 20,000", rate: 1, label: "1% — Pendapatan RM 5,001 – RM 20,000" },
  { range: "RM 20,001 – RM 35,000", rate: 3, label: "3% — Pendapatan RM 20,001 – RM 35,000" },
  { range: "RM 35,001 – RM 50,000", rate: 6, label: "6% — Pendapatan RM 35k–RM 50k (PCB ~RM50–RM150)" },
  { range: "RM 50,001 – RM 70,000", rate: 11, label: "11% — Pendapatan RM 50k–RM 70k (PCB ~RM200–RM450)" },
  { range: "RM 70,001 – RM 100,000", rate: 19, label: "19% — Pendapatan RM 70k–RM 100k (Lazim Cikgu DG44–DG48)" },
  { range: "RM 100,001 – RM 400,000", rate: 25, label: "25% — Pendapatan RM 100k–RM 400k (PCB >RM1,000)" },
  { range: "RM 400,001 – RM 600,000", rate: 26, label: "26% — Pendapatan RM 400k–RM 600k" },
  { range: "RM 600,001 – RM 2,000,000", rate: 28, label: "28% — Pendapatan RM 600k–RM 2,000,000" },
  { range: "> RM 2,000,000", rate: 30, label: "30% — Pendapatan Melebihi RM 2,000,000" },
];

export function getRateFromIncome(income: number): number {
  if (income <= 5000) return 0;
  if (income <= 20000) return 1;
  if (income <= 35000) return 3;
  if (income <= 50000) return 6;
  if (income <= 70000) return 11;
  if (income <= 100000) return 19;
  if (income <= 400000) return 25;
  if (income <= 600000) return 26;
  if (income <= 2000000) return 28;
  return 30;
}

export function calculateTaxRelief(input: {
  employmentStatus: EmploymentStatus;
  includeIndividualRelief: boolean;
  frequency: ContributionFrequency;
  lifeContribution: number;
  medicalContribution: number;
  taxMode: TaxInputMode;
  taxBracketRate: number;
  taxableIncome: number;
}) {
  const maxLifeLimit = input.employmentStatus === "gov_pension" ? 7000 : 3000;
  const maxMedicalLimit = 4000;
  const maxInsuranceLimit = maxLifeLimit + maxMedicalLimit;
  const individualReliefAmount = input.includeIndividualRelief ? 9000 : 0;
  const maxCombinedLimit = individualReliefAmount + maxInsuranceLimit;

  const annualLife = input.frequency === "monthly" ? input.lifeContribution * 12 : input.lifeContribution;
  const annualMed = input.frequency === "monthly" ? input.medicalContribution * 12 : input.medicalContribution;
  const totalAnnualContribution = annualLife + annualMed;
  const monthlyContributionEquivalent = totalAnnualContribution / 12;

  const eligibleLifeRelief = Math.min(annualLife, maxLifeLimit);
  const eligibleMedRelief = Math.min(annualMed, maxMedicalLimit);
  const eligibleInsuranceRelief = eligibleLifeRelief + eligibleMedRelief;
  const totalEligibleRelief = individualReliefAmount + eligibleInsuranceRelief;

  const effectiveTaxRate = input.taxMode === "bracket" ? input.taxBracketRate : getRateFromIncome(input.taxableIncome);

  const annualTaxSavings = totalEligibleRelief * (effectiveTaxRate / 100);
  const monthlyTaxSavings = annualTaxSavings / 12;

  const insuranceTaxSavingsAnnual = eligibleInsuranceRelief * (effectiveTaxRate / 100);
  const insuranceTaxSavingsMonthly = insuranceTaxSavingsAnnual / 12;

  const netMonthlyCost = Math.max(0, monthlyContributionEquivalent - insuranceTaxSavingsMonthly);
  const netAnnualCost = Math.max(0, totalAnnualContribution - insuranceTaxSavingsAnnual);
  const subsidyPercent = totalAnnualContribution > 0 ? (insuranceTaxSavingsAnnual / totalAnnualContribution) * 100 : 0;

  return {
    maxLifeLimit,
    maxMedicalLimit,
    maxInsuranceLimit,
    individualReliefAmount,
    maxCombinedLimit,
    annualLife,
    annualMed,
    totalAnnualContribution,
    monthlyContributionEquivalent,
    eligibleLifeRelief,
    eligibleMedRelief,
    eligibleInsuranceRelief,
    totalEligibleRelief,
    effectiveTaxRate,
    annualTaxSavings,
    monthlyTaxSavings,
    insuranceTaxSavingsAnnual,
    insuranceTaxSavingsMonthly,
    netMonthlyCost,
    netAnnualCost,
    subsidyPercent,
  };
}
