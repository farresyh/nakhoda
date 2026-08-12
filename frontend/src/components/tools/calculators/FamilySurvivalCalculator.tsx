"use client";

import React, { useRef, useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Button from "@/components/ui/button/Button";
import { AlertTriangle, CheckCircle2, Siren } from "lucide-react";
import CalculatorGrid from "../CalculatorGrid";
import CollapsibleFields from "../CollapsibleFields";
import FormulaInfo from "../FormulaInfo";
import { formatRM } from "../rm";

type Result = {
  months: number;
  years: number;
  remMonths: number;
  totalExp: number;
  spouse: number;
  shortfall: number;
  totalSavings: number;
  totalDebts: number;
  netSavings: number;
  debtRows: [string, number][];
};

const num = (v: string) => parseFloat(v) || 0;

// docs/adr.md ADR-046 #4 — verbatim from family-survival-calculator.html
// ("Tempoh Survival Keluarga"): months = netSavings / shortfall, sentinel
// 9999 = "∞" (spouse income already covers all expenses).
export default function FamilySurvivalCalculator() {
  const [income, setIncome] = useState("");
  const [spouseIncome, setSpouseIncome] = useState("");
  const [living, setLiving] = useState("");
  const [school, setSchool] = useState("");
  const [otherExp, setOtherExp] = useState("");
  const [homeLoan, setHomeLoan] = useState("");
  const [carLoan, setCarLoan] = useState("");
  const [ptptn, setPtptn] = useState("");
  const [creditCard, setCreditCard] = useState("");
  const [personalLoan, setPersonalLoan] = useState("");
  const [otherDebt, setOtherDebt] = useState("");
  const [savings, setSavings] = useState("");
  const [epf, setEpf] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<Result | null>(null);
  const resultRef = useRef<HTMLDivElement>(null);

  function calculate() {
    if (!num(income) && !num(living)) {
      setError("Sila isi sekurang-kurangnya pendapatan dan perbelanjaan hidup.");
      setResult(null);
      return;
    }
    setError(null);

    const spouse = num(spouseIncome);
    const totalExp = num(living) + num(school) + num(otherExp);
    const totalDebts = num(homeLoan) + num(carLoan) + num(ptptn) + num(creditCard) + num(personalLoan) + num(otherDebt);
    const totalSavings = num(savings) + num(epf);
    const netSavings = totalSavings - totalDebts;
    const shortfall = Math.max(0, totalExp - spouse);
    const months = shortfall > 0 ? Math.max(0, Math.floor(netSavings / shortfall)) : netSavings > 0 ? 9999 : 0;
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

    setResult({ months, years, remMonths, totalExp, spouse, shortfall, totalSavings, totalDebts, netSavings, debtRows });
    requestAnimationFrame(() => resultRef.current?.scrollIntoView({ behavior: "smooth", block: "start" }));
  }

  const alert = result
    ? result.months >= 9999
      ? { tone: "success" as const, Icon: CheckCircle2, text: "Pasangan anda mampu menanggung keluarga tanpa simpanan." }
      : result.months < 6
        ? { tone: "error" as const, Icon: Siren, text: "Kritikal — keluarga hanya mampu bertahan kurang dari 6 bulan!" }
        : result.months < 24
          ? { tone: "warning" as const, Icon: AlertTriangle, text: "Berisiko — keluarga bertahan kurang dari 2 tahun." }
          : { tone: "warning" as const, Icon: AlertTriangle, text: "Simpanan ada, tapi berapa lama cukup?" }
    : null;

  const alertClasses = {
    success: "bg-success-500/15 text-white",
    error: "bg-white/15 text-white",
    warning: "bg-white/15 text-white",
  };

  return (
    <CalculatorGrid>
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between">
          <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Tempoh Survival Keluarga</h4>
          <FormulaInfo title="Tempoh Survival Keluarga">
            <p>
              <strong>Shortfall Bulanan</strong> = max(0, Jumlah Perbelanjaan − Pendapatan Pasangan)
            </p>
            <p>
              <strong>Tempoh (bulan)</strong> = (Simpanan + EPF − Jumlah Hutang) ÷ Shortfall Bulanan
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">Jika shortfall = 0 dan baki simpanan positif, tempoh dianggap tanpa had (∞).</p>
          </FormulaInfo>
        </div>
        <p className="mb-5 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Berapa lama keluarga boleh bertahan jika ketua keluarga tiada?
        </p>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Field label="Pendapatan Bulanan Anda (RM)" placeholder="cth. 5000" value={income} onChange={setIncome} />
          <Field label="Pendapatan Bulanan Pasangan (RM)" placeholder="0 jika tiada" value={spouseIncome} onChange={setSpouseIncome} />
        </div>
        <div className="mt-4">
          <Field label="Perbelanjaan Hidup (RM)" placeholder="cth. 2000" value={living} onChange={setLiving} />
        </div>
        <div className="mt-4">
          <Field label="Simpanan Tunai / Tabung Kecemasan (RM)" placeholder="0" value={savings} onChange={setSavings} />
        </div>

        <CollapsibleFields label="Butiran lain (yuran sekolah, hutang, EPF)">
          <Field label="Yuran Sekolah / Pendidikan (RM)" placeholder="0" value={school} onChange={setSchool} />
          <Field label="Lain-lain Perbelanjaan (RM)" placeholder="0" value={otherExp} onChange={setOtherExp} />
          <Field label="KWSP / EPF (RM)" placeholder="0" value={epf} onChange={setEpf} />
          <Field label="Baki Pinjaman Rumah (RM)" placeholder="0" value={homeLoan} onChange={setHomeLoan} />
          <Field label="Baki Pinjaman Kereta (RM)" placeholder="0" value={carLoan} onChange={setCarLoan} />
          <Field label="Baki PTPTN (RM)" placeholder="0" value={ptptn} onChange={setPtptn} />
          <Field label="Baki Kad Kredit (RM)" placeholder="0" value={creditCard} onChange={setCreditCard} />
          <Field label="Baki Pinjaman Peribadi (RM)" placeholder="0" value={personalLoan} onChange={setPersonalLoan} />
          <Field label="Lain-lain Hutang (RM)" placeholder="0" value={otherDebt} onChange={setOtherDebt} />
        </CollapsibleFields>

        {error && <p className="mt-3 text-theme-sm text-error-500">{error}</p>}
        <Button className="mt-5 w-full" onClick={calculate}>
          Kira Tempoh Survival
        </Button>
      </div>

      {result && alert && (
        <div ref={resultRef} className="rounded-xl bg-error-600 p-5 text-white">
          <div className="text-center text-theme-sm text-white/75">Tempoh Keluarga Boleh Bertahan</div>
          <div className="text-center text-4xl font-black">{result.months >= 9999 ? "∞" : `${result.months} bulan`}</div>
          <div className="mb-3 text-center text-theme-sm text-white/75">
            {result.months >= 9999
              ? "Pendapatan pasangan mencukupi — tiada shortfall"
              : result.years > 0
                ? `${result.years} tahun ${result.remMonths > 0 ? result.remMonths + " bulan" : ""}`
                : "Kurang dari setahun"}
          </div>
          <div className={`mb-3 flex items-center gap-2 rounded-2xl px-4 py-3 text-theme-sm font-bold ${alertClasses[alert.tone]}`}>
            <alert.Icon size={18} />
            {alert.text}
          </div>
          <div className="divide-y divide-white/15 text-theme-sm">
            <WhiteRow label="Jumlah perbelanjaan hidup sebulan" value={formatRM(result.totalExp)} />
            <WhiteRow label="Tolak pendapatan pasangan" value={`− ${formatRM(result.spouse)}`} />
            <WhiteRow label="Kekurangan (shortfall) sebulan" value={formatRM(result.shortfall)} bold />
            <WhiteRow label="Jumlah simpanan + KWSP" value={formatRM(result.totalSavings)} />
            <WhiteRow label="Tolak jumlah hutang tertunggak" value={`− ${formatRM(result.totalDebts)}`} />
            <WhiteRow label="Baki simpanan bersih" value={formatRM(result.netSavings)} bold />
            <WhiteRow label="Tempoh bertahan" value={result.months >= 9999 ? "∞" : `${result.months} bulan`} bold />
          </div>
          {result.debtRows.length > 0 && (
            <div className="mt-3 border-t border-white/15 pt-3">
              <div className="mb-2 text-[11px] font-bold text-white/60">PECAHAN HUTANG TERTUNGGAK</div>
              {result.debtRows.map(([label, v]) => (
                <div key={label} className="flex justify-between py-1 text-theme-xs text-white/75">
                  <span>{label}</span>
                  <span>{formatRM(v)}</span>
                </div>
              ))}
            </div>
          )}
        </div>
      )}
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
      <Input type="number" placeholder={placeholder} value={value} onChange={(e) => onChange(e.target.value)} />
    </div>
  );
}

function WhiteRow({ label, value, bold }: { label: string; value: string; bold?: boolean }) {
  return (
    <div className="flex items-center justify-between py-2">
      <span className={bold ? "font-black text-white" : "text-white/75"}>{label}</span>
      <span className={bold ? "font-black text-white" : "text-white"}>{value}</span>
    </div>
  );
}
