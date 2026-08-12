"use client";

import React, { useRef, useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Button from "@/components/ui/button/Button";
import CalculatorGrid from "../CalculatorGrid";
import FormulaInfo from "../FormulaInfo";
import { ResultCard, ResultRow } from "../ResultCard";
import { formatRM } from "../rm";

type Result = {
  years: number;
  totalPaid: number;
  cashValue: number;
  monthly: number;
  startYear: number;
  endYear: number;
};

// docs/adr.md ADR-046 #4 — verbatim from cash-value-calculator.html:
// cashValue = (monthly * 12 * years) * 0.40 (BNM regulation).
export default function CashValueCalculator() {
  const currentYear = new Date().getFullYear();
  const [monthly, setMonthly] = useState("");
  const [startYear, setStartYear] = useState("");
  const [endYear, setEndYear] = useState(String(currentYear));
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<Result | null>(null);
  const resultRef = useRef<HTMLDivElement>(null);

  function calculate() {
    const m = parseFloat(monthly) || 0;
    const sy = parseInt(startYear) || 0;
    const ey = parseInt(endYear) || 0;

    if (!m || !sy || !ey) {
      setError("Please fill in all fields.");
      setResult(null);
      return;
    }
    if (sy > ey) {
      setError("Start year cannot be after current year.");
      setResult(null);
      return;
    }

    setError(null);
    const years = ey - sy + 1;
    const totalPaid = m * 12 * years;
    const cashValue = totalPaid * 0.4;
    setResult({ years, totalPaid, cashValue, monthly: m, startYear: sy, endYear: ey });
    requestAnimationFrame(() => resultRef.current?.scrollIntoView({ behavior: "smooth", block: "start" }));
  }

  return (
    <CalculatorGrid>
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between">
          <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Cash Value Calculator</h4>
          <FormulaInfo title="Cash Value Calculator">
            <p>
              <strong>Jumlah Sumbangan</strong> = Sumbangan Bulanan × 12 × Bilangan Tahun
            </p>
            <p>
              <strong>Cash Value</strong> = Jumlah Sumbangan × 40% (peraturan BNM)
            </p>
          </FormulaInfo>
        </div>
        <p className="mb-5 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Estimate policy cash value based on BNM 40% regulation
        </p>
        <div className="space-y-4">
          <div>
            <Label htmlFor="cv-monthly">Monthly Contribution (RM)</Label>
            <Input id="cv-monthly" type="number" placeholder="e.g. 150" value={monthly} onChange={(e) => setMonthly(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="cv-start">Policy Start Year</Label>
            <Input id="cv-start" type="number" placeholder="e.g. 2018" value={startYear} onChange={(e) => setStartYear(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="cv-end">Current Year</Label>
            <Input id="cv-end" type="number" value={endYear} onChange={(e) => setEndYear(e.target.value)} />
          </div>
        </div>
        {error && <p className="mt-3 text-theme-sm text-error-500">{error}</p>}
        <Button className="mt-5 w-full" onClick={calculate}>
          Calculate Cash Value
        </Button>
      </div>

      {result && (
        <div ref={resultRef}>
          <ResultCard>
            <div className="text-center text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Estimated Cash Value</div>
            <div className="text-center text-4xl font-black text-brand-800 dark:text-brand-500">{formatRM(result.cashValue)}</div>
            <div className="mb-5 text-center text-theme-xs text-gray-400 dark:text-obsidian-outline">BNM regulation — 40% of total contributions</div>
            <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              <ResultRow label="Monthly contribution" value={formatRM(result.monthly)} />
              <ResultRow label="Years of payment" value={`${result.years} yrs (${result.startYear} – ${result.endYear})`} />
              <ResultRow label="Annual contribution" value={formatRM(result.monthly * 12)} />
              <ResultRow label="Total contributions" value={formatRM(result.totalPaid)} />
              <ResultRow label="Cash value (× 40%)" value={formatRM(result.cashValue)} bold tone="brand" />
            </div>
          </ResultCard>
        </div>
      )}
    </CalculatorGrid>
  );
}
