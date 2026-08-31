"use client";

import React, { useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Badge from "@/components/ui/badge/Badge";
import { Sparkles } from "lucide-react";
import CalculatorGrid from "../CalculatorGrid";
import FormulaInfo from "../FormulaInfo";
import { ResultCard, ResultRow } from "../ResultCard";
import { formatRM } from "../rm";

// docs/adr.md ADR-046 #4 — verbatim from cash-value-calculator.html:
// cashValue = (monthly * 12 * years) * 0.40 (BNM regulation).
export default function CashValueCalculator() {
  const currentYear = new Date().getFullYear();
  const [monthly, setMonthly] = useState("200");
  const [startYear, setStartYear] = useState("2020");
  const [endYear, setEndYear] = useState(String(currentYear));

  const m = parseFloat(monthly) || 0;
  const sy = parseInt(startYear) || currentYear;
  const ey = parseInt(endYear) || currentYear;

  const isInvalidRange = sy > ey;
  const years = !isInvalidRange ? Math.max(1, ey - sy + 1) : 0;
  const totalPaid = m * 12 * years;
  const cashValue = totalPaid * 0.4;

  return (
    <CalculatorGrid>
      {/* Input Column */}
      <div className="w-full min-w-0 rounded-xl border border-gray-200 bg-white p-4 sm:p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between gap-2">
          <h4 className="text-base sm:text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
            Cash Value Calculator
          </h4>
          <FormulaInfo title="Cash Value Calculator (BNM 40%)">
            <p>
              <strong>Jumlah Sumbangan</strong> = Sumbangan Bulanan × 12 × Bilangan Tahun
            </p>
            <p>
              <strong>Cash Value</strong> = Jumlah Sumbangan × 40% (peraturan BNM)
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
              *Anggaran nilai serahan tunai minimum berdasarkan garis panduan Bank Negara Malaysia (BNM).
            </p>
          </FormulaInfo>
        </div>
        <p className="mb-4 text-theme-xs sm:text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Anggaran nilai tunai polisi berdasarkan peraturan 40% Bank Negara Malaysia (BNM).
        </p>

        <div className="space-y-4">
          {/* Monthly Contribution */}
          <div>
            <div className="mb-1 flex flex-wrap items-center justify-between gap-1">
              <Label htmlFor="cv-monthly" className="!mb-0">
                Sumbangan / Caruman Bulanan (RM)
              </Label>
              <span className="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">
                Bulanan
              </span>
            </div>
            <Input
              id="cv-monthly"
              type="number"
              placeholder="cth: 200"
              value={monthly}
              onChange={(e) => setMonthly(e.target.value)}
            />
            <div className="mt-1 flex flex-wrap gap-1.5">
              {[100, 150, 200, 300, 500].map((preset) => (
                <button
                  key={preset}
                  type="button"
                  onClick={() => setMonthly(String(preset))}
                  className="rounded-md bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600 hover:bg-gray-200 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant dark:hover:bg-white/10"
                >
                  {formatRM(preset)}/bln
                </button>
              ))}
            </div>
          </div>

          {/* Policy Start Year */}
          <div>
            <Label htmlFor="cv-start">Tahun Mula Polisi (Start Year)</Label>
            <Input
              id="cv-start"
              type="number"
              placeholder="cth: 2020"
              value={startYear}
              onChange={(e) => setStartYear(e.target.value)}
            />
          </div>

          {/* Current Year */}
          <div>
            <Label htmlFor="cv-end">Tahun Semasa / Matang (End Year)</Label>
            <Input
              id="cv-end"
              type="number"
              placeholder={String(currentYear)}
              value={endYear}
              onChange={(e) => setEndYear(e.target.value)}
            />
          </div>

          {isInvalidRange && (
            <div className="rounded-lg bg-error-50 p-2.5 text-theme-xs font-medium text-error-700 dark:bg-error-500/10 dark:text-error-400">
              *Tahun mula ({sy}) tidak boleh melebihi tahun semasa/matang ({ey}).
            </div>
          )}
        </div>
      </div>

      {/* Result Column */}
      <div className="w-full min-w-0 space-y-4">
        <ResultCard tone="default" className="!p-4 sm:!p-5">
          <div className="mb-3 flex items-center justify-between gap-2">
            <span className="text-theme-xs sm:text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">
              Anggaran Nilai Tunai (Cash Value)
            </span>
            <Badge color="success">BNM 40% Rule</Badge>
          </div>

          {/* Hero Number */}
          <div className="mb-4 rounded-xl sm:rounded-2xl bg-brand-50 p-4 sm:p-5 text-center dark:bg-brand-500/10">
            <div className="text-[11px] sm:text-theme-xs font-medium uppercase tracking-wider text-gray-500 dark:text-obsidian-on-surface-variant">
              Nilai Tunai Terkumpul (Anggaran Serahan)
            </div>
            <div className="mt-1 text-2xl sm:text-3xl lg:text-4xl font-black text-brand-800 dark:text-brand-500">
              {formatRM(cashValue)}
            </div>
            <div className="mt-2 inline-flex flex-wrap items-center justify-center gap-1 rounded-full bg-white/80 px-2.5 py-1 text-theme-xs sm:text-theme-sm font-semibold text-brand-700 shadow-sm dark:bg-obsidian-surface-container dark:text-brand-400">
              <Sparkles size={13} className="shrink-0" />
              <span>Tempoh Caruman: <strong>{years} Tahun ({sy} – {ey})</strong></span>
            </div>
          </div>

          {/* Breakdown Rows */}
          <div className="divide-y divide-gray-100 text-theme-xs sm:text-theme-sm dark:divide-obsidian-outline-variant">
            <ResultRow label="Caruman Bulanan" value={formatRM(m)} />
            <ResultRow label="Caruman Setahun" value={formatRM(m * 12)} />
            <ResultRow label="Tempoh Caruman Polisi" value={`${years} Tahun (${sy} – ${ey})`} />
            <ResultRow label="Jumlah Caruman Kasar Terkumpul" value={formatRM(totalPaid)} bold />
            <ResultRow
              label="Anggaran Nilai Tunai (Kadar 40%)"
              value={formatRM(cashValue)}
              bold
              tone="brand"
            />
          </div>
        </ResultCard>
      </div>
    </CalculatorGrid>
  );
}
