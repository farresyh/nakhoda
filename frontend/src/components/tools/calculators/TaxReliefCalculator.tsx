"use client";

import React, { useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Select from "@/components/form/Select";
import Badge from "@/components/ui/badge/Badge";
import { DollarSign, Info, Sparkles, TrendingDown, UserCheck } from "lucide-react";
import CalculatorGrid from "../CalculatorGrid";
import FormulaInfo from "../FormulaInfo";
import { ResultCard, ResultRow } from "../ResultCard";
import { formatRM } from "../rm";

type EmploymentStatus = "gov_pension" | "gov_kwsp_private";
type ContributionFrequency = "monthly" | "annual";
type TaxInputMode = "bracket" | "income";

interface TaxBracket {
  range: string;
  rate: number;
  label: string;
  notes?: string;
}

const TAX_BRACKETS: TaxBracket[] = [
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

function getRateFromIncome(income: number): number {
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

export default function TaxReliefCalculator() {
  const [employmentStatus, setEmploymentStatus] = useState<EmploymentStatus>("gov_pension");
  const [includeIndividualRelief, setIncludeIndividualRelief] = useState(true);
  const [frequency, setFrequency] = useState<ContributionFrequency>("monthly");
  const [lifeContribution, setLifeContribution] = useState("300");
  const [medicalContribution, setMedicalContribution] = useState("250");
  const [taxMode, setTaxMode] = useState<TaxInputMode>("bracket");
  const [taxBracketRate, setTaxBracketRate] = useState<number>(19);
  const [taxableIncome, setTaxableIncome] = useState("85000");

  // Limits based on employment status
  const maxLifeLimit = employmentStatus === "gov_pension" ? 7000 : 3000;
  const maxMedicalLimit = 4000;
  const maxInsuranceLimit = maxLifeLimit + maxMedicalLimit;

  // Individual Relief (LHDN S46(1)(a))
  const individualReliefAmount = includeIndividualRelief ? 9000 : 0;
  const maxCombinedLimit = individualReliefAmount + maxInsuranceLimit;

  // Numerical inputs
  const lifeInput = parseFloat(lifeContribution) || 0;
  const medInput = parseFloat(medicalContribution) || 0;
  const incomeInput = parseFloat(taxableIncome) || 0;

  // Annualize contribution
  const annualLife = frequency === "monthly" ? lifeInput * 12 : lifeInput;
  const annualMed = frequency === "monthly" ? medInput * 12 : medInput;
  const totalAnnualContribution = annualLife + annualMed;
  const monthlyContributionEquivalent = totalAnnualContribution / 12;

  // Eligible Tax Relief (Capped at LHDN limits)
  const eligibleLifeRelief = Math.min(annualLife, maxLifeLimit);
  const eligibleMedRelief = Math.min(annualMed, maxMedicalLimit);
  const eligibleInsuranceRelief = eligibleLifeRelief + eligibleMedRelief;
  const totalEligibleRelief = individualReliefAmount + eligibleInsuranceRelief;

  // Resolved Tax Rate
  const effectiveTaxRate = taxMode === "bracket" ? taxBracketRate : getRateFromIncome(incomeInput);

  // Total Tax Savings (e-Filing Total)
  const annualTaxSavings = totalEligibleRelief * (effectiveTaxRate / 100);
  const monthlyTaxSavings = annualTaxSavings / 12;

  // Insurance-Only Specific Tax Savings (For Net Cost & Pitching)
  const insuranceTaxSavingsAnnual = eligibleInsuranceRelief * (effectiveTaxRate / 100);
  const insuranceTaxSavingsMonthly = insuranceTaxSavingsAnnual / 12;

  // Net Cost & Pitching Metrics
  const netMonthlyCost = Math.max(0, monthlyContributionEquivalent - insuranceTaxSavingsMonthly);
  const netAnnualCost = Math.max(0, totalAnnualContribution - insuranceTaxSavingsAnnual);
  const subsidyPercent =
    totalAnnualContribution > 0 ? (insuranceTaxSavingsAnnual / totalAnnualContribution) * 100 : 0;

  return (
    <CalculatorGrid>
      {/* Input Form Column */}
      <div className="w-full min-w-0 rounded-xl border border-gray-200 bg-white p-4 sm:p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between gap-2">
          <h4 className="text-base sm:text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
            Kalkulator Pelepasan Cukai
          </h4>
          <FormulaInfo title="Pelepasan Cukai Individu & Insurans (LHDN)">
            <p>
              <strong>1. Pelepasan Asas Individu (RM 9,000):</strong> Diberikan secara automatik oleh LHDN di bawah Seksyen 46(1)(a) Akta Cukai Pendapatan 1967 kepada setiap pembayar cukai warganegara.
            </p>
            <p>
              <strong>2. Kakitangan Kerajaan (Berpencen):</strong> Pelepasan penuh Insurans Nyawa sehingga{" "}
              <strong>RM 7,000</strong> + Insurans Perubatan & Pendidikan sehingga <strong>RM 4,000</strong> (Jumlah Insurans: <strong>RM 11,000</strong> | Keseluruhan: <strong>RM 20,000</strong>).
            </p>
            <p>
              <strong>3. Kerajaan (KWSP) & Swasta:</strong> Pelepasan Insurans Nyawa terhad kepada{" "}
              <strong>RM 3,000</strong> (berkongsi had KWSP RM 4,000) + Insurans Perubatan & Pendidikan sehingga{" "}
              <strong>RM 4,000</strong> (Jumlah Insurans: <strong>RM 7,000</strong> | Keseluruhan: <strong>RM 16,000</strong>).
            </p>
            <p>
              <strong>Penjimatan Cukai Tahunan</strong> = Jumlah Pelepasan Diiktiraf × Kadar Cukai Marginal (%)
            </p>
            <p>
              <strong>Penjimatan Cukai Bulanan</strong> = Penjimatan Tahunan ÷ 12
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
              *Penjimatan cukai adalah nilai anggaran pemulangan wang tunai (tax refund) atau pengurangan bayaran cukai LHDN semasa e-Filing.
            </p>
          </FormulaInfo>
        </div>
        <p className="mb-4 text-theme-xs sm:text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Kira anggaran penjimatan cukai tahunan & bulanan serta kos bersih perlindungan takaful pelanggan.
        </p>

        <div className="space-y-4">
          {/* Status Pekerjaan */}
          <div>
            <Label htmlFor="tax-employment-status">Status Skim Pekerjaan</Label>
            <Select
              options={[
                {
                  value: "gov_pension",
                  label: "Kerajaan — Skim Berpencen (Insurans Max RM 11,000)",
                },
                {
                  value: "gov_kwsp_private",
                  label: "Kerajaan (KWSP) / Swasta (Insurans Max RM 7,000)",
                },
              ]}
              defaultValue={employmentStatus}
              onChange={(v) => setEmploymentStatus(v as EmploymentStatus)}
            />
            <div className="mt-1.5 flex items-center gap-1.5 text-theme-xs text-brand-600 dark:text-brand-400">
              <Info size={13} className="shrink-0" />
              <span>
                {employmentStatus === "gov_pension"
                  ? "Had Insurans: Nyawa RM 7,000 + Perubatan RM 4,000"
                  : "Had Insurans: Nyawa RM 3,000 + Perubatan RM 4,000"}
              </span>
            </div>
          </div>

          {/* Toggle Pelepasan Asas Diri Individu (RM 9,000) */}
          <div className="rounded-xl border border-gray-100 bg-gray-50/70 p-3.5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container-high/50">
            <label className="flex items-center justify-between gap-3 cursor-pointer">
              <div className="min-w-0 pr-2">
                <div className="flex items-center gap-1.5">
                  <UserCheck size={15} className="shrink-0 text-brand-600 dark:text-brand-400" />
                  <span className="text-theme-xs sm:text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">
                    Pelepasan Asas Diri (RM 9,000)
                  </span>
                </div>
                <p className="mt-0.5 text-[11px] text-gray-500 dark:text-obsidian-on-surface-variant">
                  Pelepasan automatik LHDN Seksyen 46(1)(a) bagi setiap warganegara
                </p>
              </div>
              <input
                type="checkbox"
                checked={includeIndividualRelief}
                onChange={(e) => setIncludeIndividualRelief(e.target.checked)}
                className="h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-500 dark:border-gray-600 dark:bg-obsidian-surface-container"
              />
            </label>
          </div>

          {/* Kekerapan Bayaran */}
          <div>
            <Label>Kekerapan Nilai Caruman Insurans</Label>
            <div className="grid grid-cols-2 gap-2">
              <button
                type="button"
                onClick={() => setFrequency("monthly")}
                className={`rounded-lg py-2 text-theme-xs sm:text-theme-sm font-medium transition ${
                  frequency === "monthly"
                    ? "bg-brand-500 text-brand-950 font-bold shadow-sm"
                    : "bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant"
                }`}
              >
                Bulanan (RM/bln)
              </button>
              <button
                type="button"
                onClick={() => setFrequency("annual")}
                className={`rounded-lg py-2 text-theme-xs sm:text-theme-sm font-medium transition ${
                  frequency === "annual"
                    ? "bg-brand-500 text-brand-950 font-bold shadow-sm"
                    : "bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant"
                }`}
              >
                Tahunan (RM/thn)
              </button>
            </div>
          </div>

          {/* Input Caruman Nyawa */}
          <div>
            <div className="mb-1 flex flex-wrap items-center justify-between gap-1">
              <Label htmlFor="tax-life" className="!mb-0">
                Caruman Nyawa / Takaful ({frequency === "monthly" ? "RM/bln" : "RM/thn"})
              </Label>
              <span className="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">
                Had: {formatRM(maxLifeLimit)}/thn
              </span>
            </div>
            <Input
              id="tax-life"
              type="number"
              placeholder={frequency === "monthly" ? "cth: 300" : "cth: 3600"}
              value={lifeContribution}
              onChange={(e) => setLifeContribution(e.target.value)}
            />
            {annualLife > maxLifeLimit && (
              <p className="mt-1 text-theme-xs text-warning-600 dark:text-orange-400">
                *Caruman ({formatRM(annualLife)}/thn) dihadkan kepada pelepasan {formatRM(maxLifeLimit)}.
              </p>
            )}
          </div>

          {/* Input Caruman Perubatan & Pendidikan */}
          <div>
            <div className="mb-1 flex flex-wrap items-center justify-between gap-1">
              <Label htmlFor="tax-med" className="!mb-0">
                Caruman Perubatan & Pendidikan ({frequency === "monthly" ? "RM/bln" : "RM/thn"})
              </Label>
              <span className="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">
                Had: {formatRM(maxMedicalLimit)}/thn
              </span>
            </div>
            <Input
              id="tax-med"
              type="number"
              placeholder={frequency === "monthly" ? "cth: 250" : "cth: 3000"}
              value={medicalContribution}
              onChange={(e) => setMedicalContribution(e.target.value)}
            />
            {annualMed > maxMedicalLimit && (
              <p className="mt-1 text-theme-xs text-warning-600 dark:text-orange-400">
                *Caruman ({formatRM(annualMed)}/thn) dihadkan kepada pelepasan {formatRM(maxMedicalLimit)}.
              </p>
            )}
          </div>

          {/* Penentuan Kadar Cukai Marginal */}
          <div className="border-t border-gray-100 pt-4 dark:border-obsidian-outline-variant">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-1">
              <Label className="!mb-0">Kadar Cukai Marginal (Tax Bracket)</Label>
              <div className="flex items-center gap-1.5">
                <button
                  type="button"
                  onClick={() => setTaxMode("bracket")}
                  className={`text-theme-xs font-semibold underline-offset-2 ${
                    taxMode === "bracket"
                      ? "text-brand-600 underline dark:text-brand-400"
                      : "text-gray-400 hover:text-gray-600 dark:text-obsidian-outline"
                  }`}
                >
                  Pilih Bracket
                </button>
                <span className="text-gray-300 dark:text-obsidian-outline">•</span>
                <button
                  type="button"
                  onClick={() => setTaxMode("income")}
                  className={`text-theme-xs font-semibold underline-offset-2 ${
                    taxMode === "income"
                      ? "text-brand-600 underline dark:text-brand-400"
                      : "text-gray-400 hover:text-gray-600 dark:text-obsidian-outline"
                  }`}
                >
                  Gaji Tahunan
                </button>
              </div>
            </div>

            {taxMode === "bracket" ? (
              <div>
                <Select
                  options={TAX_BRACKETS.map((b) => ({
                    value: String(b.rate),
                    label: b.label,
                  }))}
                  defaultValue={String(taxBracketRate)}
                  onChange={(v) => setTaxBracketRate(parseFloat(v) || 0)}
                />
                <p className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  Petunjuk: Cikgu DG44–DG48 atau PCB ~RM500–RM1k biasanya berkadar <strong>19%</strong>.
                </p>
              </div>
            ) : (
              <div>
                <Input
                  id="taxable-income"
                  type="number"
                  placeholder="cth: 85000"
                  value={taxableIncome}
                  onChange={(e) => setTaxableIncome(e.target.value)}
                />
                <div className="mt-1.5 flex flex-wrap items-center justify-between gap-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  <span>Pendapatan Bercukai: {formatRM(incomeInput)}/thn</span>
                  <span className="font-bold text-brand-600 dark:text-brand-400">
                    Kadar: {effectiveTaxRate}%
                  </span>
                </div>
              </div>
            )}
          </div>
        </div>
      </div>

      {/* Result Column */}
      <div className="w-full min-w-0 space-y-4">
        <ResultCard tone="default" className="!p-4 sm:!p-5">
          <div className="mb-3 flex items-center justify-between gap-2">
            <span className="text-theme-xs sm:text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">
              Ringkasan Penjimatan Cukai
            </span>
            <Badge color="success">
              {includeIndividualRelief
                ? `e-Filing Penuh (Max ${formatRM(maxCombinedLimit)})`
                : `Insurans Sahaja (Max ${formatRM(maxInsuranceLimit)})`}
            </Badge>
          </div>

          {/* Big Headline Hero */}
          <div className="mb-4 rounded-xl sm:rounded-2xl bg-brand-50 p-4 sm:p-5 text-center dark:bg-brand-500/10">
            <div className="text-[11px] sm:text-theme-xs font-medium uppercase tracking-wider text-gray-500 dark:text-obsidian-on-surface-variant">
              {includeIndividualRelief
                ? "Anggaran Pemulangan Cukai e-Filing (Termasuk Diri RM 9k)"
                : "Anggaran Pemulangan Cukai Dari Insurans Sahaja"}
            </div>
            <div className="mt-1 text-2xl sm:text-3xl lg:text-4xl font-black text-brand-800 dark:text-brand-500">
              {formatRM(annualTaxSavings)}
            </div>
            <div className="mt-2 inline-flex flex-wrap items-center justify-center gap-1 rounded-full bg-white/80 px-2.5 py-1 text-theme-xs sm:text-theme-sm font-semibold text-brand-700 shadow-sm dark:bg-obsidian-surface-container dark:text-brand-400">
              <Sparkles size={13} className="shrink-0" />
              <span>Penjimatan Setara: <strong>{formatRM(monthlyTaxSavings)} / bulan</strong></span>
            </div>
          </div>

          {/* Pitch Insight Card: Net Cost */}
          {monthlyContributionEquivalent > 0 && (
            <div className="mb-4 rounded-xl border border-success-200 bg-success-50/50 p-3.5 sm:p-4 dark:border-success-500/20 dark:bg-success-500/10">
              <div className="flex items-center gap-1.5 font-bold text-success-800 dark:text-success-400 text-theme-xs sm:text-theme-sm">
                <TrendingDown size={15} className="shrink-0" />
                <span>Analisis Kos Bersih Sebenar Caruman Insurans</span>
              </div>
              <div className="mt-2.5 grid grid-cols-3 gap-1.5 sm:gap-2 text-center">
                <div className="rounded-lg bg-white/60 p-2 dark:bg-obsidian-surface-container">
                  <div className="text-[10px] sm:text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">Caruman Asal</div>
                  <div className="mt-0.5 text-[11px] sm:text-theme-sm font-bold text-gray-800 dark:text-obsidian-on-surface truncate">
                    {formatRM(monthlyContributionEquivalent)}/bln
                  </div>
                </div>
                <div className="rounded-lg bg-white/60 p-2 dark:bg-obsidian-surface-container">
                  <div className="text-[10px] sm:text-theme-xs text-success-600 dark:text-success-400">Subsidi Cukai</div>
                  <div className="mt-0.5 text-[11px] sm:text-theme-sm font-bold text-success-600 dark:text-success-400 truncate">
                    − {formatRM(insuranceTaxSavingsMonthly)}/bln
                  </div>
                </div>
                <div className="rounded-lg bg-success-100/70 p-2 dark:bg-success-500/20">
                  <div className="text-[10px] sm:text-theme-xs font-semibold text-success-800 dark:text-success-300">Kos Bersih</div>
                  <div className="mt-0.5 text-[11px] sm:text-theme-sm font-black text-success-800 dark:text-success-300 truncate">
                    {formatRM(netMonthlyCost)}/bln
                  </div>
                </div>
              </div>
              <p className="mt-2.5 text-[11px] sm:text-theme-xs leading-relaxed text-success-700 dark:text-success-400">
                💡 <strong>Kelebihan Pelanggan:</strong> Daripada caruman RM {Math.round(monthlyContributionEquivalent).toLocaleString()}/bln, kos bersih hanya <strong>{formatRM(netMonthlyCost)}/bln</strong> kerana LHDN memberi subsidi tunai <strong>{subsidyPercent.toFixed(1)}%</strong> ({formatRM(insuranceTaxSavingsAnnual)}/thn)!
              </p>
            </div>
          )}

          {/* Breakdown Rows */}
          <div className="divide-y divide-gray-100 text-theme-xs sm:text-theme-sm dark:divide-obsidian-outline-variant">
            <ResultRow
              label="Skim Pekerjaan"
              value={
                employmentStatus === "gov_pension"
                  ? "Kerajaan Berpencen"
                  : "Kerajaan (KWSP) / Swasta"
              }
            />
            {includeIndividualRelief && (
              <ResultRow
                label="Pelepasan Asas Diri (LHDN)"
                tag="Automatik"
                value={formatRM(9000)}
                bold
                tone="brand"
              />
            )}
            <ResultRow
              label="Caruman Nyawa Setahun"
              tag={`Had: ${formatRM(maxLifeLimit)}`}
              value={formatRM(annualLife)}
            />
            <ResultRow
              label="Pelepasan Nyawa Layak"
              value={formatRM(eligibleLifeRelief)}
              tone="brand"
            />
            <ResultRow
              label="Caruman Perubatan Setahun"
              tag={`Had: ${formatRM(maxMedicalLimit)}`}
              value={formatRM(annualMed)}
            />
            <ResultRow
              label="Pelepasan Perubatan Layak"
              value={formatRM(eligibleMedRelief)}
              tone="brand"
            />
            <ResultRow
              label="Jumlah Pelepasan Diiktiraf"
              tag={`Max: ${formatRM(maxCombinedLimit)}`}
              value={formatRM(totalEligibleRelief)}
              bold
            />
            <ResultRow
              label="Kadar Cukai Marginal"
              value={`${effectiveTaxRate}%`}
              bold
            />
            <ResultRow
              label="Jumlah Pemulangan Cukai (Refund)"
              value={formatRM(annualTaxSavings)}
              bold
              tone="success"
            />
            <ResultRow
              label="Penjimatan Bulanan Setara"
              value={`${formatRM(monthlyTaxSavings)} / bulan`}
              bold
              tone="success"
            />
            {includeIndividualRelief && (
              <ResultRow
                label="Penjimatan Dari Insurans Sahaja"
                value={`${formatRM(insuranceTaxSavingsAnnual)} / tahun (${formatRM(insuranceTaxSavingsMonthly)}/bln)`}
                tone="brand"
              />
            )}
            <ResultRow
              label="Kos Bersih Caruman (Setahun)"
              value={formatRM(netAnnualCost)}
              bold
            />
          </div>
        </ResultCard>

        {/* Quick Tax Bracket Reference Card */}
        <div className="rounded-xl border border-gray-200 bg-white p-3.5 sm:p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
          <h5 className="mb-2.5 flex items-center gap-1.5 text-[11px] sm:text-theme-xs font-bold uppercase tracking-wider text-gray-500 dark:text-obsidian-on-surface-variant">
            <DollarSign size={13} className="shrink-0" />
            Jadual Anggaran Penjimatan Maksimum (Pelepasan Penuh RM 20k)
          </h5>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-[11px] sm:text-theme-xs">
              <thead>
                <tr className="border-b border-gray-100 text-gray-400 dark:border-obsidian-outline-variant dark:text-obsidian-outline">
                  <th className="pb-1.5 font-medium">Pendapatan</th>
                  <th className="pb-1.5 font-medium">Kadar</th>
                  <th className="pb-1.5 font-medium text-right">e-Filing (RM 20k)</th>
                  <th className="pb-1.5 font-medium text-right">Insurans Sahaja (RM 11k)</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50 dark:divide-obsidian-outline-variant/50">
                <tr className={effectiveTaxRate === 6 ? "bg-brand-50/50 font-bold dark:bg-brand-500/10" : ""}>
                  <td className="py-1 text-gray-700 dark:text-obsidian-on-surface">RM 35k – RM 50k</td>
                  <td className="py-1 text-gray-500 dark:text-obsidian-on-surface-variant">6%</td>
                  <td className="py-1 text-right font-medium text-brand-600 dark:text-brand-400">RM 1,200 (RM 100/bln)</td>
                  <td className="py-1 text-right text-gray-500 dark:text-obsidian-on-surface-variant">RM 660</td>
                </tr>
                <tr className={effectiveTaxRate === 11 ? "bg-brand-50/50 font-bold dark:bg-brand-500/10" : ""}>
                  <td className="py-1 text-gray-700 dark:text-obsidian-on-surface">RM 50k – RM 70k</td>
                  <td className="py-1 text-gray-500 dark:text-obsidian-on-surface-variant">11%</td>
                  <td className="py-1 text-right font-medium text-brand-600 dark:text-brand-400">RM 2,200 (RM 183/bln)</td>
                  <td className="py-1 text-right text-gray-500 dark:text-obsidian-on-surface-variant">RM 1,210</td>
                </tr>
                <tr className={effectiveTaxRate === 19 ? "bg-brand-50/50 font-bold dark:bg-brand-500/10" : ""}>
                  <td className="py-1 text-gray-700 dark:text-obsidian-on-surface">RM 70k – RM 100k (Cikgu)</td>
                  <td className="py-1 text-gray-500 dark:text-obsidian-on-surface-variant">19%</td>
                  <td className="py-1 text-right font-medium text-brand-600 dark:text-brand-400">RM 3,800 (RM 316/bln)</td>
                  <td className="py-1 text-right text-gray-500 dark:text-obsidian-on-surface-variant">RM 2,090</td>
                </tr>
                <tr className={effectiveTaxRate === 25 ? "bg-brand-50/50 font-bold dark:bg-brand-500/10" : ""}>
                  <td className="py-1 text-gray-700 dark:text-obsidian-on-surface">RM 100k – RM 400k</td>
                  <td className="py-1 text-gray-500 dark:text-obsidian-on-surface-variant">25%</td>
                  <td className="py-1 text-right font-medium text-brand-600 dark:text-brand-400">RM 5,000 (RM 416/bln)</td>
                  <td className="py-1 text-right text-gray-500 dark:text-obsidian-on-surface-variant">RM 2,750</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </CalculatorGrid>
  );
}
