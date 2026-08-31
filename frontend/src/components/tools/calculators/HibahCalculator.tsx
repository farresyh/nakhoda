"use client";

import React, { useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Select from "@/components/form/Select";
import Badge from "@/components/ui/badge/Badge";
import { ShieldCheck } from "lucide-react";
import CalculatorGrid from "../CalculatorGrid";
import CollapsibleFields from "../CollapsibleFields";
import FormulaInfo from "../FormulaInfo";
import { ResultCard, ResultRow } from "../ResultCard";
import { formatRM } from "../rm";

// docs/adr.md ADR-046 #4 — verbatim from hibah-calculator.html: years =
// min(baseYears, 60-age), hibah = max(0, income*12*years + debts - assets).
export default function HibahCalculator() {
  const [age, setAge] = useState("30");
  const [status, setStatus] = useState<"single" | "married_5" | "married">("married");
  const [income, setIncome] = useState("5000");
  const [home, setHome] = useState("300000");
  const [car, setCar] = useState("40000");
  const [other, setOther] = useState("0");
  const [savings, setSavings] = useState("25000");
  const [coverage, setCoverage] = useState("50000");

  const ageNum = parseInt(age) || 0;
  const incomeNum = parseFloat(income) || 0;
  const homeNum = parseFloat(home) || 0;
  const carNum = parseFloat(car) || 0;
  const otherNum = parseFloat(other) || 0;
  const savingsNum = parseFloat(savings) || 0;
  const coverageNum = parseFloat(coverage) || 0;

  const isRetired = ageNum >= 60;
  const baseYears = status === "single" ? 3 : status === "married_5" ? 5 : 10;
  const yearsToRetire = Math.max(0, 60 - ageNum);
  const years = Math.min(baseYears, yearsToRetire);
  const capped = years < baseYears && !isRetired;

  const incomeBlock = incomeNum * 12 * years;
  const totalDebts = homeNum + carNum + otherNum;
  const totalAssets = savingsNum + coverageNum;
  const hibah = Math.max(0, incomeBlock + totalDebts - totalAssets);

  return (
    <CalculatorGrid>
      {/* Input Column */}
      <div className="w-full min-w-0 rounded-xl border border-gray-200 bg-white p-4 sm:p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between gap-2">
          <h4 className="text-base sm:text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
            Hibah Calculator
          </h4>
          <FormulaInfo title="Hibah Calculator (Penggantian Pendapatan)">
            <p>
              <strong>Tahun Perlindungan</strong> = min(3 tahun bujang / 5 tahun berkahwin / 10 tahun berkahwin, 60 − umur)
            </p>
            <p>
              <strong>Hibah</strong> = (Pendapatan Bulanan × 12 × Tahun) + Jumlah Hutang − (Simpanan + Perlindungan Sedia Ada)
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
              *Formula standard industri untuk penggantian pendapatan (Income Replacement) & pelupusan liabiliti.
            </p>
          </FormulaInfo>
        </div>
        <p className="mb-4 text-theme-xs sm:text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Anggarkan jumlah perlindungan pampasan Hibah Takaful yang diperlukan pelanggan.
        </p>

        <div className="space-y-4">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <Label htmlFor="hibah-age">Umur Pelanggan</Label>
              <Input
                id="hibah-age"
                type="number"
                placeholder="cth: 30"
                value={age}
                onChange={(e) => setAge(e.target.value)}
              />
            </div>
            <div>
              <Label htmlFor="hibah-income">Pendapatan Bulanan (RM)</Label>
              <Input
                id="hibah-income"
                type="number"
                placeholder="cth: 5000"
                value={income}
                onChange={(e) => setIncome(e.target.value)}
              />
            </div>
          </div>

          <div className="flex flex-wrap gap-1.5">
            {[3000, 5000, 8000, 12000].map((preset) => (
              <button
                key={preset}
                type="button"
                onClick={() => setIncome(String(preset))}
                className="rounded-md bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600 hover:bg-gray-200 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant dark:hover:bg-white/10"
              >
                Gaji {formatRM(preset)}
              </button>
            ))}
          </div>

          <div>
            <Label htmlFor="hibah-status">Status Perkahwinan & Sasaran Perlindungan</Label>
            <Select
              options={[
                { value: "single", label: "Bujang — 3 Tahun Penggantian Pendapatan" },
                { value: "married_5", label: "Berkahwin — 5 Tahun Penggantian Pendapatan" },
                { value: "married", label: "Berkahwin — 10 Tahun Penggantian Pendapatan" },
              ]}
              defaultValue={status}
              onChange={(v) => setStatus(v as "single" | "married_5" | "married")}
            />
          </div>

          <div>
            <Label htmlFor="hibah-home">Baki Pembiayaan Rumah (RM)</Label>
            <Input
              id="hibah-home"
              type="number"
              placeholder="0"
              value={home}
              onChange={(e) => setHome(e.target.value)}
            />
          </div>

          <div>
            <Label htmlFor="hibah-savings">Simpanan Tunai & KWSP (RM)</Label>
            <Input
              id="hibah-savings"
              type="number"
              placeholder="0"
              value={savings}
              onChange={(e) => setSavings(e.target.value)}
            />
          </div>

          <CollapsibleFields label="Butiran liabiliti lain (kereta, hutang lain, takaful sedia ada)">
            <div>
              <Label htmlFor="hibah-car">Baki Pinjaman Kereta (RM)</Label>
              <Input
                id="hibah-car"
                type="number"
                placeholder="0"
                value={car}
                onChange={(e) => setCar(e.target.value)}
              />
            </div>
            <div>
              <Label htmlFor="hibah-other">Lain-lain Liabiliti / Hutang Peribadi (RM)</Label>
              <Input
                id="hibah-other"
                type="number"
                placeholder="0"
                value={other}
                onChange={(e) => setOther(e.target.value)}
              />
            </div>
            <div>
              <Label htmlFor="hibah-coverage">Perlindungan Takaful Sedia Ada (RM)</Label>
              <Input
                id="hibah-coverage"
                type="number"
                placeholder="0"
                value={coverage}
                onChange={(e) => setCoverage(e.target.value)}
              />
            </div>
          </CollapsibleFields>

          {isRetired && (
            <div className="rounded-lg bg-warning-50 p-2.5 text-theme-xs font-medium text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">
              *Umur 60 tahun ialah umur persaraan standard. Penggantian pendapatan aktif diselaraskan kepada 0 tahun.
            </div>
          )}
        </div>
      </div>

      {/* Result Column */}
      <div className="w-full min-w-0 space-y-4">
        <ResultCard tone="default" className="!p-4 sm:!p-5">
          <div className="mb-3 flex items-center justify-between gap-2">
            <span className="text-theme-xs sm:text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">
              Anggaran Keperluan Hibah Takaful
            </span>
            <Badge color="success">
              {capped ? `${years} Tahun (Had Umur 60)` : `${years} Tahun Perlindungan`}
            </Badge>
          </div>

          {/* Hero Card */}
          <div className="mb-4 rounded-xl sm:rounded-2xl bg-brand-50 p-4 sm:p-5 text-center dark:bg-brand-500/10">
            <div className="text-[11px] sm:text-theme-xs font-medium uppercase tracking-wider text-gray-500 dark:text-obsidian-on-surface-variant">
              Jumlah Hibah Disyorkan (Pampasan Tunai)
            </div>
            <div className="mt-1 text-2xl sm:text-3xl lg:text-4xl font-black text-brand-800 dark:text-brand-500">
              {formatRM(hibah)}
            </div>
            <div className="mt-2 inline-flex flex-wrap items-center justify-center gap-1 rounded-full bg-white/80 px-2.5 py-1 text-theme-xs sm:text-theme-sm font-semibold text-brand-700 shadow-sm dark:bg-obsidian-surface-container dark:text-brand-400">
              <ShieldCheck size={13} className="shrink-0" />
              <span>Gaji {formatRM(incomeNum)}/bln × {years} Tahun + Liabiliti</span>
            </div>
          </div>

          {/* Breakdown Rows */}
          <div className="divide-y divide-gray-100 text-theme-xs sm:text-theme-sm dark:divide-obsidian-outline-variant">
            <ResultRow
              label="Penggantian Pendapatan"
              tag={`RM ${incomeNum.toLocaleString()} × 12 × ${years} thn`}
              value={formatRM(incomeBlock)}
              bold
            />
            {homeNum > 0 && <ResultRow label="Hutang Rumah" value={formatRM(homeNum)} />}
            {carNum > 0 && <ResultRow label="Hutang Kereta" value={formatRM(carNum)} />}
            {otherNum > 0 && <ResultRow label="Hutang Lain-lain" value={formatRM(otherNum)} />}
            {savingsNum > 0 && (
              <ResultRow
                label="Tolak Simpanan & KWSP"
                value={`− ${formatRM(savingsNum)}`}
                tone="success"
              />
            )}
            {coverageNum > 0 && (
              <ResultRow
                label="Tolak Takaful Sedia Ada"
                value={`− ${formatRM(coverageNum)}`}
                tone="success"
              />
            )}
            <ResultRow
              label="Jumlah Bersih Hibah Diperlukan"
              value={formatRM(hibah)}
              bold
              tone="brand"
            />
          </div>
        </ResultCard>
      </div>
    </CalculatorGrid>
  );
}
