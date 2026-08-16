"use client";

import React, { useRef, useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Select from "@/components/form/Select";
import Button from "@/components/ui/button/Button";
import CalculatorGrid from "../CalculatorGrid";
import CollapsibleFields from "../CollapsibleFields";
import FormulaInfo from "../FormulaInfo";
import { ResultCard, ResultRow } from "../ResultCard";
import { formatRM } from "../rm";

type Result = {
  hibah: number;
  years: number;
  capped: boolean;
  incomeBlock: number;
  income: number;
  home: number;
  car: number;
  other: number;
  savings: number;
  coverage: number;
};

// docs/adr.md ADR-046 #4 — verbatim from hibah-calculator.html: years =
// min(baseYears, 60-age), hibah = max(0, income*12*years + debts - assets).
// Deviation (founder-authorised 2026-08-17): added a third marital option
// "married_5" (5-year income replacement) alongside the source's single=3 /
// married=10 — same formula, different baseYears multiplier.
export default function HibahCalculator() {
  const [age, setAge] = useState("");
  const [status, setStatus] = useState<"single" | "married_5" | "married">("single");
  const [income, setIncome] = useState("");
  const [home, setHome] = useState("");
  const [car, setCar] = useState("");
  const [other, setOther] = useState("");
  const [savings, setSavings] = useState("");
  const [coverage, setCoverage] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<Result | null>(null);
  const resultRef = useRef<HTMLDivElement>(null);

  function calculate() {
    const ageNum = parseInt(age) || 0;
    const incomeNum = parseFloat(income) || 0;
    const homeNum = parseFloat(home) || 0;
    const carNum = parseFloat(car) || 0;
    const otherNum = parseFloat(other) || 0;
    const savingsNum = parseFloat(savings) || 0;
    const coverageNum = parseFloat(coverage) || 0;

    if (!ageNum || !incomeNum) {
      setError("Please enter age and monthly income.");
      setResult(null);
      return;
    }
    if (ageNum >= 60) {
      setError("Retirement age is 60. Please enter an age below 60.");
      setResult(null);
      return;
    }

    setError(null);
    const baseYears = status === "single" ? 3 : status === "married_5" ? 5 : 10;
    const yearsToRetire = 60 - ageNum;
    const years = Math.min(baseYears, yearsToRetire);
    const capped = years < baseYears;

    const incomeBlock = incomeNum * 12 * years;
    const totalDebts = homeNum + carNum + otherNum;
    const totalAssets = savingsNum + coverageNum;
    const hibah = Math.max(0, incomeBlock + totalDebts - totalAssets);

    setResult({
      hibah,
      years,
      capped,
      incomeBlock,
      income: incomeNum,
      home: homeNum,
      car: carNum,
      other: otherNum,
      savings: savingsNum,
      coverage: coverageNum,
    });
    requestAnimationFrame(() => resultRef.current?.scrollIntoView({ behavior: "smooth", block: "start" }));
  }

  return (
    <CalculatorGrid>
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between">
          <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Hibah Calculator</h4>
          <FormulaInfo title="Hibah Calculator">
            <p>
              <strong>Tahun Perlindungan</strong> = min(3 tahun bujang / 5 tahun berkahwin / 10 tahun berkahwin, 60 − umur)
            </p>
            <p>
              <strong>Hibah</strong> = (Pendapatan Bulanan × 12 × Tahun) + Jumlah Hutang − (Simpanan + Perlindungan
              Sedia Ada)
            </p>
          </FormulaInfo>
        </div>
        <p className="mb-5 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Estimate the takaful coverage your client needs</p>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <Label htmlFor="hibah-age">Age</Label>
            <Input id="hibah-age" type="number" placeholder="e.g. 30" value={age} onChange={(e) => setAge(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="hibah-income">Monthly Income (RM)</Label>
            <Input id="hibah-income" type="number" placeholder="e.g. 5000" value={income} onChange={(e) => setIncome(e.target.value)} />
          </div>
        </div>
        <div className="mt-4">
          <Label htmlFor="hibah-status">Marital Status</Label>
          <Select
            options={[
              { value: "single", label: "Single — 3 years income replacement" },
              { value: "married_5", label: "Married — 5 years income replacement" },
              { value: "married", label: "Married — 10 years income replacement" },
            ]}
            defaultValue="single"
            onChange={(v) => setStatus(v as "single" | "married_5" | "married")}
          />
        </div>

        <div className="mt-4">
          <Label htmlFor="hibah-home">Home Loan (RM)</Label>
          <Input id="hibah-home" type="number" placeholder="0" value={home} onChange={(e) => setHome(e.target.value)} />
        </div>
        <div className="mt-4">
          <Label htmlFor="hibah-savings">Savings & EPF (RM)</Label>
          <Input id="hibah-savings" type="number" placeholder="0" value={savings} onChange={(e) => setSavings(e.target.value)} />
        </div>

        <CollapsibleFields label="Butiran lain (kereta, hutang lain, perlindungan sedia ada)">
          <div>
            <Label htmlFor="hibah-car">Car Loan (RM)</Label>
            <Input id="hibah-car" type="number" placeholder="0" value={car} onChange={(e) => setCar(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="hibah-other">Other Debts (RM)</Label>
            <Input id="hibah-other" type="number" placeholder="0" value={other} onChange={(e) => setOther(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="hibah-coverage">Existing Takaful / Insurance (RM)</Label>
            <Input id="hibah-coverage" type="number" placeholder="0" value={coverage} onChange={(e) => setCoverage(e.target.value)} />
          </div>
        </CollapsibleFields>

        {error && <p className="mt-3 text-theme-sm text-error-500">{error}</p>}
        <Button className="mt-5 w-full" onClick={calculate}>
          Calculate
        </Button>
      </div>

      {result && (
        <div ref={resultRef}>
          <ResultCard>
            <div className="text-center text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Estimated Hibah Needed</div>
            <div className="text-center text-4xl font-black text-brand-800 dark:text-brand-500">{formatRM(result.hibah)}</div>
            <div className="mb-5 text-center text-theme-xs text-gray-400 dark:text-obsidian-outline">
              {result.capped ? `Years capped at ${result.years} (retirement at 60)` : `Based on ${result.years}-year income replacement`}
            </div>
            <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              <ResultRow
                label="Income replacement"
                tag={`RM ${result.income.toLocaleString()} × 12 × ${result.years} yrs`}
                value={formatRM(result.incomeBlock)}
              />
              {result.home > 0 && <ResultRow label="Home loan" value={formatRM(result.home)} />}
              {result.car > 0 && <ResultRow label="Car loan" value={formatRM(result.car)} />}
              {result.other > 0 && <ResultRow label="Other debts" value={formatRM(result.other)} />}
              {result.savings > 0 && <ResultRow label="Savings & EPF" value={`− ${formatRM(result.savings)}`} tone="success" />}
              {result.coverage > 0 && <ResultRow label="Existing coverage" value={`− ${formatRM(result.coverage)}`} tone="success" />}
              <ResultRow label="Hibah Needed" value={formatRM(result.hibah)} bold tone="brand" />
            </div>
          </ResultCard>
        </div>
      )}
    </CalculatorGrid>
  );
}
