"use client";

import React, { useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import { TrendingDown, TrendingUp } from "lucide-react";
import CalculatorGrid from "../CalculatorGrid";
import FormulaInfo from "../FormulaInfo";
import { ResultCard } from "../ResultCard";
import { formatRM } from "../rm";

// docs/adr.md ADR-046 #4 — every score band/weight ported verbatim from
// bsc-calculator.html (FWD Balanced Scorecard quarterly payout estimator).
const PR_SNAPSHOTS: Record<number, { date: string; next: string }> = {
  1: { date: "31 December", next: "Q2" },
  2: { date: "31 March", next: "Q3" },
  3: { date: "30 June", next: "Q4" },
  4: { date: "30 September", next: "Q1 (next year)" },
};

function scoreCFF(cases: number) {
  if (cases <= 0) return { score: 0, label: "0%", tone: "error" as const };
  if (cases <= 2) return { score: 1, label: "100%", tone: "success" as const };
  if (cases === 3) return { score: 1.25, label: "125%", tone: "success" as const };
  return { score: 1.5, label: "150%", tone: "success" as const };
}

function scorePR1(pr: number) {
  if (pr >= 95) return { score: 1.5, label: "150%", tone: "success" as const };
  if (pr >= 92.5) return { score: 1.25, label: "125%", tone: "success" as const };
  if (pr >= 90) return { score: 1, label: "100%", tone: "success" as const };
  if (pr >= 85) return { score: 0.75, label: "75%", tone: "warning" as const };
  return { score: 0, label: "0%", tone: "error" as const };
}

function scorePR2(pr: number) {
  if (pr >= 90) return { score: 1.5, label: "150%", tone: "success" as const };
  if (pr >= 85) return { score: 1.25, label: "125%", tone: "success" as const };
  if (pr >= 80) return { score: 1, label: "100%", tone: "success" as const };
  if (pr >= 75) return { score: 0.75, label: "75%", tone: "warning" as const };
  return { score: 0, label: "0%", tone: "error" as const };
}

const TONE_TEXT: Record<"success" | "warning" | "error", string> = {
  success: "text-success-600 dark:text-success-500",
  warning: "text-warning-600 dark:text-orange-400",
  error: "text-error-600 dark:text-error-500",
};

function fmtSigned(n: number): string {
  return (n >= 0 ? "+" : "-") + " " + formatRM(n);
}

export default function BscCalculator() {
  const [quarter, setQuarter] = useState(1);
  const [ace, setAce] = useState("");
  const [cases, setCases] = useState("");
  const [pr1, setPr1] = useState("");
  const [pr2, setPr2] = useState("");
  const [hasComp, setHasComp] = useState(false);
  const [cpdDone, setCpdDone] = useState(false);

  const snap = PR_SNAPSHOTS[quarter];
  const casesNum = cases === "" ? 0 : Math.max(0, Math.floor(parseFloat(cases) || 0));
  const pr1Num = pr1 === "" ? 0 : parseFloat(pr1) || 0;
  const pr2Num = pr2 === "" ? 0 : parseFloat(pr2) || 0;
  const aceNum = parseFloat(ace) || 0;

  const showResult = ace !== "" && aceNum > 0 && (pr1 !== "" || pr2 !== "");

  const cff = scoreCFF(casesNum);
  const kpi2a = scorePR1(pr1Num);
  const kpi2b = scorePR2(pr2Num);
  const comp = { score: hasComp ? 0 : 1, label: hasComp ? "0%" : "100%", tone: hasComp ? ("error" as const) : ("success" as const) };
  const cpd = { score: cpdDone ? 1 : 0, label: cpdDone ? "100%" : "0%", tone: cpdDone ? ("success" as const) : ("error" as const) };

  const bscScore = cff.score * 0.2 + kpi2a.score * 0.25 + kpi2b.score * 0.3 + comp.score * 0.1 + cpd.score * 0.15;
  const baseComm = aceNum * 0.32;
  const adjComm = baseComm * bscScore;
  const diff = adjComm - baseComm;
  const isSurplus = diff >= 0;
  const scoreTone = bscScore >= 1 ? "success" : bscScore >= 0.75 ? "warning" : "error";

  const otherScore = kpi2a.score * 0.25 + kpi2b.score * 0.3 + comp.score * 0.1 + cpd.score * 0.15;
  const tiers = [
    { label: "0 cases", score: 0 },
    { label: "1–2 cases", score: 1 },
    { label: "3 cases", score: 1.25 },
    { label: "4+ cases", score: 1.5 },
  ];
  const currentTierIdx = casesNum <= 0 ? 0 : casesNum <= 2 ? 1 : casesNum === 3 ? 2 : 3;

  const rows = [
    { name: "CFF (Cases)", weight: "20%", wt: 0.2, ...cff, tag: `${casesNum} case${casesNum !== 1 ? "s" : ""}` },
    { name: "KPI 2A — 1st Yr PR", weight: "25%", wt: 0.25, ...kpi2a, tag: pr1 === "" ? "—" : `${pr1Num}%` },
    { name: "KPI 2B — 2nd Yr PR", weight: "30%", wt: 0.3, ...kpi2b, tag: pr2 === "" ? "—" : `${pr2Num}%` },
    { name: "Complaints", weight: "10%", wt: 0.1, ...comp, tag: "" },
    { name: "CPD", weight: "15%", wt: 0.15, ...cpd, tag: "" },
  ];

  return (
    <CalculatorGrid>
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between">
          <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">BSC Calculator</h4>
          <FormulaInfo title="BSC Calculator">
            <p>
              <strong>BSC Score</strong> = CFF×20% + KPI2A×25% + KPI2B×30% + Complaints×10% + CPD×15%
            </p>
            <p>
              <strong>Komisen Asas</strong> = ACE × 32%
            </p>
            <p>
              <strong>Komisen Diselaraskan</strong> = Komisen Asas × BSC Score
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
              CFF: 0 case=0% · 1–2=100% · 3=125% · 4+=150%. KPI2A (1st Yr PR): ≥95%=150% · ≥92.5%=125% · ≥90%=100% ·
              ≥85%=75% · else 0%. KPI2B (2nd Yr PR): ≥90%=150% · ≥85%=125% · ≥80%=100% · ≥75%=75% · else 0%.
            </p>
          </FormulaInfo>
        </div>
        <p className="mb-5 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">FWD Balanced Scorecard Quarterly Payout Estimator</p>

        <Label>Quarter</Label>
        <div className="mb-4 flex flex-wrap gap-2">
          {[1, 2, 3, 4].map((q) => (
            <button
              key={q}
              type="button"
              onClick={() => setQuarter(q)}
              className={`rounded-lg border-2 px-4 py-2 text-theme-sm font-bold ${
                quarter === q
                  ? "border-brand-500 bg-brand-500 text-brand-950"
                  : "border-gray-200 text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
              }`}
            >
              Q{q}
            </button>
          ))}
        </div>
        <p className="mb-4 rounded-xl bg-blue-light-50 p-3 text-theme-xs text-blue-light-500 dark:bg-blue-light-500/15">
          These values are your PR as of <strong>{snap.date}</strong> — improvements after that date affect{" "}
          <strong>{snap.next}</strong> only.
        </p>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <Label htmlFor="bsc-ace">Quarter ACE (RM)</Label>
            <Input id="bsc-ace" type="number" placeholder="e.g. 15000" value={ace} onChange={(e) => setAce(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="bsc-cases">Cases Issued This Quarter</Label>
            <Input id="bsc-cases" type="number" placeholder="0" value={cases} onChange={(e) => setCases(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="bsc-pr1">KPI 2A — 1st Year PR (%)</Label>
            <Input id="bsc-pr1" type="number" placeholder="e.g. 91" value={pr1} onChange={(e) => setPr1(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="bsc-pr2">KPI 2B — 2nd Year PR (%)</Label>
            <Input id="bsc-pr2" type="number" placeholder="e.g. 82" value={pr2} onChange={(e) => setPr2(e.target.value)} />
          </div>
        </div>

        <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
          <ToggleRow labelOn="No Complaints" labelOff="Has Complaints" value={!hasComp} onChange={(v) => setHasComp(!v)} />
          <ToggleRow labelOn="CPD Completed" labelOff="CPD Not Completed" value={cpdDone} onChange={setCpdDone} />
        </div>
      </div>

      {showResult && (
        <ResultCard>
          <div className="text-center text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">BSC Score</div>
          <div className={`text-center text-5xl font-black ${TONE_TEXT[scoreTone]}`}>{(bscScore * 100).toFixed(1)}%</div>
          <div className="mb-4 text-center text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
            Base Commission × {(bscScore * 100).toFixed(1)}%
          </div>

          <div className={`mb-4 rounded-2xl border p-4 ${isSurplus ? "border-success-200 bg-success-50 dark:border-success-500/20 dark:bg-success-500/10" : "border-error-200 bg-error-50 dark:border-error-500/20 dark:bg-error-500/10"}`}>
            <div className="flex items-center justify-between py-1 text-theme-sm">
              <span className="font-bold text-gray-600 dark:text-obsidian-on-surface-variant">Base Commission (ACE × 32%)</span>
              <span className="font-bold text-gray-800 dark:text-obsidian-on-surface">{formatRM(baseComm)}</span>
            </div>
            <div className="flex items-center justify-between py-1 text-theme-sm">
              <span className="font-bold text-gray-600 dark:text-obsidian-on-surface-variant">BSC Adjusted ({(bscScore * 100).toFixed(1)}%)</span>
              <span className="font-bold text-gray-800 dark:text-obsidian-on-surface">{formatRM(adjComm)}</span>
            </div>
            <div className="mt-2 flex items-center justify-between border-t border-black/10 pt-2 dark:border-white/10">
              <span className="flex items-center gap-1.5 font-black text-gray-800 dark:text-obsidian-on-surface">
                {isSurplus ? <TrendingUp size={18} className="text-success-600" /> : <TrendingDown size={18} className="text-error-600" />}
                {isSurplus ? "Surplus" : "Shortfall"}
              </span>
              <span className={`text-xl font-black ${isSurplus ? "text-success-600 dark:text-success-500" : "text-error-600 dark:text-error-500"}`}>
                {fmtSigned(diff)}
              </span>
            </div>
          </div>

          <div className="mb-4 divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
            {rows.map((r) => (
              <div key={r.name} className="flex items-center gap-2 py-2 text-theme-xs">
                <span className="flex-1 text-gray-600 dark:text-obsidian-on-surface-variant">
                  {r.name}
                  {r.tag && <span className="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-bold text-gray-500 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">{r.tag}</span>}
                </span>
                <span className="w-10 text-right text-gray-400 dark:text-obsidian-outline">{r.weight}</span>
                <span className={`w-14 text-right font-bold ${TONE_TEXT[r.tone]}`}>{r.label}</span>
                <span className={`w-14 text-right font-bold ${TONE_TEXT[r.tone]}`}>{(r.score * r.wt * 100).toFixed(1)}%</span>
              </div>
            ))}
            <div className="flex items-center justify-between py-2 text-theme-sm font-black">
              <span className="text-gray-800 dark:text-obsidian-on-surface">BSC Score</span>
              <span className={TONE_TEXT[scoreTone]}>{(bscScore * 100).toFixed(1)}%</span>
            </div>
          </div>

          <div className="mb-2 border-t border-gray-100 pt-4 text-theme-sm font-bold text-gray-800 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface">
            Case Impact
          </div>
          <div className="space-y-2">
            {tiers.map((t, i) => {
              const ts = t.score * 0.2 + otherScore;
              const tp = baseComm * ts;
              const delta = tp - adjComm;
              const isCurrent = i === currentTierIdx;
              return (
                <div
                  key={t.label}
                  className={`flex items-center gap-3 rounded-xl px-3 py-2 text-theme-sm ${
                    isCurrent ? "border-2 border-brand-500 bg-brand-50 dark:bg-brand-500/10" : "bg-gray-50 dark:bg-obsidian-surface-container-high"
                  }`}
                >
                  <span className="min-w-[52px] font-black text-gray-800 dark:text-obsidian-on-surface">{t.label}</span>
                  <span className="flex-1 font-bold text-gray-800 dark:text-obsidian-on-surface">{formatRM(tp)}</span>
                  {isCurrent ? (
                    <span className="font-bold text-brand-800 dark:text-brand-500">now</span>
                  ) : delta > 0 ? (
                    <span className="font-bold text-success-600 dark:text-success-500">+{formatRM(delta)}</span>
                  ) : (
                    <span className="font-bold text-error-600 dark:text-error-500">-{formatRM(Math.abs(delta))}</span>
                  )}
                </div>
              );
            })}
          </div>
        </ResultCard>
      )}
    </CalculatorGrid>
  );
}

function ToggleRow({
  labelOn,
  labelOff,
  value,
  onChange,
}: {
  labelOn: string;
  labelOff: string;
  value: boolean;
  onChange: (v: boolean) => void;
}) {
  return (
    <div className="flex gap-2">
      <button
        type="button"
        onClick={() => onChange(true)}
        className={`flex-1 rounded-xl border-2 px-3 py-3 text-theme-sm font-bold ${
          value
            ? "border-success-500 bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-500"
            : "border-gray-200 text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
        }`}
      >
        {labelOn}
      </button>
      <button
        type="button"
        onClick={() => onChange(false)}
        className={`flex-1 rounded-xl border-2 px-3 py-3 text-theme-sm font-bold ${
          !value
            ? "border-error-500 bg-error-50 text-error-600 dark:bg-error-500/10 dark:text-error-500"
            : "border-gray-200 text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
        }`}
      >
        {labelOff}
      </button>
    </div>
  );
}
