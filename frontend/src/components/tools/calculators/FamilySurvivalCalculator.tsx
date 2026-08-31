"use client";

import React, { useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Badge from "@/components/ui/badge/Badge";
import { AlertTriangle, CheckCircle2, Siren } from "lucide-react";
import CalculatorGrid from "../CalculatorGrid";
import CollapsibleFields from "../CollapsibleFields";
import FormulaInfo from "../FormulaInfo";
import { ResultCard, ResultRow } from "../ResultCard";
import { formatRM } from "../rm";

const num = (v: string) => parseFloat(v) || 0;

// docs/adr.md ADR-046 #4 — verbatim from family-survival-calculator.html
// ("Tempoh Survival Keluarga"): months = netSavings / shortfall, sentinel
// 9999 = "∞" (spouse income already covers all expenses).
export default function FamilySurvivalCalculator() {
  const [income, setIncome] = useState("5000");
  const [spouseIncome, setSpouseIncome] = useState("0");
  const [living, setLiving] = useState("2500");
  const [school, setSchool] = useState("300");
  const [otherExp, setOtherExp] = useState("200");
  const [homeLoan, setHomeLoan] = useState("1200");
  const [carLoan, setCarLoan] = useState("600");
  const [ptptn, setPtptn] = useState("150");
  const [creditCard, setCreditCard] = useState("0");
  const [personalLoan, setPersonalLoan] = useState("0");
  const [otherDebt, setOtherDebt] = useState("0");
  const [savings, setSavings] = useState("15000");
  const [epf, setEpf] = useState("35000");

  const spouse = num(spouseIncome);
  const totalExp = num(living) + num(school) + num(otherExp);
  const totalDebts =
    num(homeLoan) +
    num(carLoan) +
    num(ptptn) +
    num(creditCard) +
    num(personalLoan) +
    num(otherDebt);
  const totalSavings = num(savings) + num(epf);
  const netSavings = totalSavings - totalDebts;
  const shortfall = Math.max(0, totalExp - spouse);
  const months =
    shortfall > 0
      ? Math.max(0, Math.floor(netSavings / shortfall))
      : netSavings > 0
        ? 9999
        : 0;
  const years = Math.floor(months / 12);
  const remMonths = months % 12;

  const debtRows: [string, number][] = (
    [
      ["Baki Pinjaman Rumah", num(homeLoan)],
      ["Baki Pinjaman Kereta", num(carLoan)],
      ["Baki PTPTN", num(ptptn)],
      ["Baki Kad Kredit", num(creditCard)],
      ["Baki Pinjaman Peribadi", num(personalLoan)],
      ["Lain-lain Hutang", num(otherDebt)],
    ] as [string, number][]
  ).filter((r) => r[1] > 0);

  const alert =
    months >= 9999
      ? {
          tone: "success" as const,
          Icon: CheckCircle2,
          title: "Sangat Stabil",
          text: "Pendapatan pasangan mencukupi untuk menanggung perbelanjaan tanpa defisit.",
        }
      : months < 6
        ? {
            tone: "error" as const,
            Icon: Siren,
            title: "Tahap Kritikal",
            text: "Keluarga hanya mampu bertahan kurang dari 6 bulan jika berlaku musibah.",
          }
        : months < 24
          ? {
              tone: "warning" as const,
              Icon: AlertTriangle,
              title: "Tahap Berisiko",
              text: "Simpanan keluarga hanya mampu bertahan kurang daripada 2 tahun.",
            }
          : {
              tone: "warning" as const,
              Icon: AlertTriangle,
              title: "Sederhana",
              text: "Simpanan mencukupi untuk tempoh sementara, disyorkan tambah pampasan.",
            };

  return (
    <CalculatorGrid>
      {/* Input Column */}
      <div className="w-full min-w-0 rounded-xl border border-gray-200 bg-white p-4 sm:p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between gap-2">
          <h4 className="text-base sm:text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
            Tempoh Survival Keluarga
          </h4>
          <FormulaInfo title="Tempoh Survival Keluarga">
            <p>
              <strong>Shortfall Bulanan</strong> = max(0, Jumlah Perbelanjaan − Pendapatan Pasangan)
            </p>
            <p>
              <strong>Tempoh (bulan)</strong> = (Simpanan + EPF − Jumlah Hutang) ÷ Shortfall Bulanan
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
              *Jika shortfall = 0 dan baki simpanan positif, tempoh dianggap tanpa had (∞).
            </p>
          </FormulaInfo>
        </div>
        <p className="mb-4 text-theme-xs sm:text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Berapa lama keluarga boleh bertahan dari segi kewangan jika ketua keluarga meninggal dunia atau hilang upaya?
        </p>

        <div className="space-y-4">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <Field
              label="Pendapatan Bulanan Anda (RM)"
              placeholder="cth: 5000"
              value={income}
              onChange={setIncome}
            />
            <Field
              label="Pendapatan Bulanan Pasangan (RM)"
              placeholder="0 jika tiada"
              value={spouseIncome}
              onChange={setSpouseIncome}
            />
          </div>

          <div>
            <Field
              label="Perbelanjaan Asas Hidup Sebulan (RM)"
              placeholder="cth: 2500"
              value={living}
              onChange={setLiving}
            />
          </div>

          <div>
            <Field
              label="Simpanan Tunai / Tabung Kecemasan (RM)"
              placeholder="0"
              value={savings}
              onChange={setSavings}
            />
          </div>

          <CollapsibleFields label="Butiran lain (yuran anak, hutang tertunggak, KWSP)">
            <Field
              label="Yuran Sekolah / Pendidikan Anak (RM)"
              placeholder="0"
              value={school}
              onChange={setSchool}
            />
            <Field
              label="Lain-lain Perbelanjaan Bulanan (RM)"
              placeholder="0"
              value={otherExp}
              onChange={setOtherExp}
            />
            <Field label="Simpanan KWSP / EPF (RM)" placeholder="0" value={epf} onChange={setEpf} />
            <Field
              label="Baki Pinjaman Rumah (RM)"
              placeholder="0"
              value={homeLoan}
              onChange={setHomeLoan}
            />
            <Field
              label="Baki Pinjaman Kereta (RM)"
              placeholder="0"
              value={carLoan}
              onChange={setCarLoan}
            />
            <Field label="Baki PTPTN (RM)" placeholder="0" value={ptptn} onChange={setPtptn} />
            <Field
              label="Baki Kad Kredit (RM)"
              placeholder="0"
              value={creditCard}
              onChange={setCreditCard}
            />
            <Field
              label="Baki Pinjaman Peribadi (RM)"
              placeholder="0"
              value={personalLoan}
              onChange={setPersonalLoan}
            />
            <Field
              label="Lain-lain Liabiliti Hutang (RM)"
              placeholder="0"
              value={otherDebt}
              onChange={setOtherDebt}
            />
          </CollapsibleFields>
        </div>
      </div>

      {/* Result Column */}
      <div className="w-full min-w-0 space-y-4">
        <ResultCard tone="default" className="!p-4 sm:!p-5">
          <div className="mb-3 flex items-center justify-between gap-2">
            <span className="text-theme-xs sm:text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">
              Analisis Tempoh Survival Keluarga
            </span>
            <Badge
              color={
                alert.tone === "success"
                  ? "success"
                  : alert.tone === "warning"
                    ? "warning"
                    : "error"
              }
            >
              {alert.title}
            </Badge>
          </div>

          {/* Hero Banner */}
          <div
            className={`mb-4 rounded-xl sm:rounded-2xl p-4 sm:p-5 text-center ${
              alert.tone === "error"
                ? "bg-error-50 dark:bg-error-500/10"
                : alert.tone === "warning"
                  ? "bg-warning-50 dark:bg-warning-500/10"
                  : "bg-success-50 dark:bg-success-500/10"
            }`}
          >
            <div className="text-[11px] sm:text-theme-xs font-medium uppercase tracking-wider text-gray-500 dark:text-obsidian-on-surface-variant">
              Tempoh Keluarga Mampu Bertahan
            </div>
            <div
              className={`mt-1 text-2xl sm:text-3xl lg:text-4xl font-black ${
                alert.tone === "error"
                  ? "text-error-700 dark:text-error-400"
                  : alert.tone === "warning"
                    ? "text-warning-800 dark:text-warning-300"
                    : "text-success-800 dark:text-success-400"
              }`}
            >
              {months >= 9999 ? "∞ Tanpa Had" : `${months} Bulan`}
            </div>
            <div className="mt-2 inline-flex flex-wrap items-center justify-center gap-1 text-theme-xs sm:text-theme-sm font-medium text-gray-700 dark:text-obsidian-on-surface-variant">
              <span>
                {months >= 9999
                  ? "Pendapatan pasangan mencukupi — tiada shortfall"
                  : years > 0
                    ? `Setara ${years} Tahun ${remMonths > 0 ? `${remMonths} Bulan` : ""}`
                    : "Kurang daripada 1 tahun"}
              </span>
            </div>
          </div>

          {/* Alert Notice Callout */}
          <div
            className={`mb-4 flex items-start gap-2 rounded-xl p-3.5 text-theme-xs sm:text-theme-sm font-medium ${
              alert.tone === "error"
                ? "border border-error-200 bg-error-50/70 text-error-800 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-300"
                : alert.tone === "warning"
                  ? "border border-warning-200 bg-warning-50/70 text-warning-800 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-300"
                  : "border border-success-200 bg-success-50/70 text-success-800 dark:border-success-500/20 dark:bg-success-500/10 dark:text-success-300"
            }`}
          >
            <alert.Icon size={18} className="shrink-0 mt-0.5" />
            <p className="leading-relaxed">{alert.text}</p>
          </div>

          {/* Breakdown Rows */}
          <div className="divide-y divide-gray-100 text-theme-xs sm:text-theme-sm dark:divide-obsidian-outline-variant">
            <ResultRow label="Jumlah Perbelanjaan Bulanan" value={formatRM(totalExp)} bold />
            <ResultRow label="Tolak Pendapatan Pasangan" value={`− ${formatRM(spouse)}`} />
            <ResultRow
              label="Kekurangan Bulanan (Shortfall)"
              value={formatRM(shortfall)}
              bold
              tone={shortfall > 0 ? "error" : "success"}
            />
            <ResultRow label="Jumlah Simpanan & KWSP" value={formatRM(totalSavings)} />
            <ResultRow label="Tolak Jumlah Liabiliti Hutang" value={`− ${formatRM(totalDebts)}`} />
            <ResultRow
              label="Baki Simpanan Bersih"
              value={formatRM(netSavings)}
              bold
              tone="brand"
            />
            <ResultRow
              label="Tempoh Bertahan"
              value={months >= 9999 ? "∞ Tanpa Had" : `${months} Bulan`}
              bold
              tone={alert.tone === "error" ? "error" : "success"}
            />
          </div>

          {debtRows.length > 0 && (
            <div className="mt-3 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
              <div className="mb-2 text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-obsidian-on-surface-variant">
                Pecahan Liabiliti Hutang
              </div>
              <div className="space-y-1.5 text-theme-xs">
                {debtRows.map(([label, v]) => (
                  <div
                    key={label}
                    className="flex justify-between text-gray-600 dark:text-obsidian-on-surface-variant"
                  >
                    <span>{label}</span>
                    <span className="font-semibold text-gray-800 dark:text-obsidian-on-surface">
                      {formatRM(v)}
                    </span>
                  </div>
                ))}
              </div>
            </div>
          )}
        </ResultCard>
      </div>
    </CalculatorGrid>
  );
}

function Field({
  label,
  placeholder,
  value,
  onChange,
}: {
  label: string;
  placeholder: string;
  value: string;
  onChange: (v: string) => void;
}) {
  return (
    <div>
      <Label>{label}</Label>
      <Input
        type="number"
        placeholder={placeholder}
        value={value}
        onChange={(e) => onChange(e.target.value)}
      />
    </div>
  );
}
