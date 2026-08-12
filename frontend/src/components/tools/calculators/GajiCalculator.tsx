"use client";

import React, { useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Badge from "@/components/ui/badge/Badge";
import CalculatorGrid from "../CalculatorGrid";
import FormulaInfo from "../FormulaInfo";
import { ResultCard } from "../ResultCard";
import { formatRM } from "../rm";

// docs/adr.md ADR-046 #4 — formula ported verbatim from tslagroup.my's
// gaji-calculator.html: bersih = pendapatan - (potongan + tambahan),
// peratus = bersih / pendapatan * 100.
export default function GajiCalculator() {
  const [pendapatan, setPendapatan] = useState("");
  const [potongan, setPotongan] = useState("");
  const [tambahan, setTambahan] = useState("");

  const p = parseFloat(pendapatan) || 0;
  const pt = parseFloat(potongan) || 0;
  const t = parseFloat(tambahan) || 0;
  const bersih = p - (pt + t);
  const pct = p > 0 ? (bersih / p) * 100 : 0;

  const status =
    p === 0
      ? { label: "Menunggu Input", color: "light" as const }
      : pct >= 90
        ? { label: "Sangat Baik", color: "success" as const }
        : pct >= 70
          ? { label: "Baik", color: "warning" as const }
          : { label: "Tinggi Potongan", color: "error" as const };

  return (
    <CalculatorGrid>
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between">
          <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Peratus Gaji Calculator</h4>
          <FormulaInfo title="Peratus Gaji Calculator">
            <p>
              <strong>Gaji Bersih</strong> = Pendapatan − (Potongan + Tambahan Potongan)
            </p>
            <p>
              <strong>Peratus Pendapatan</strong> = Gaji Bersih ÷ Pendapatan × 100%
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">Status: ≥90% Sangat Baik · ≥70% Baik · &lt;70% Tinggi Potongan.</p>
          </FormulaInfo>
        </div>
        <p className="mb-5 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          Kira gaji bersih dan peratus pendapatan selepas potongan.
        </p>
        <div className="space-y-4">
          <div>
            <Label htmlFor="pendapatan">Jumlah Pendapatan</Label>
            <Input id="pendapatan" type="number" placeholder="Contoh: 5000" value={pendapatan} onChange={(e) => setPendapatan(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="potongan">Jumlah Potongan</Label>
            <Input id="potongan" type="number" placeholder="Contoh: 800" value={potongan} onChange={(e) => setPotongan(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="tambahan">Penambahan Potongan</Label>
            <Input id="tambahan" type="number" placeholder="Contoh: 200" value={tambahan} onChange={(e) => setTambahan(e.target.value)} />
          </div>
        </div>
      </div>

      <ResultCard>
        <h4 className="mb-4 text-theme-sm font-semibold text-gray-800 dark:text-obsidian-on-surface">Keputusan</h4>
        <div className="mb-4 rounded-2xl bg-brand-50 p-5 dark:bg-brand-500/10">
          <div className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">Gaji Bersih</div>
          <div className="text-2xl font-black text-brand-800 dark:text-brand-500">{formatRM(bersih)}</div>
        </div>
        <div className="rounded-2xl bg-brand-50 p-5 dark:bg-brand-500/10">
          <div className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">Peratus Pendapatan</div>
          <div className="mt-1 text-3xl font-black text-brand-800 dark:text-brand-500">{pct.toFixed(2)}%</div>
          <div className="mt-3">
            <Badge color={status.color}>{status.label}</Badge>
          </div>
          <div className="mt-4 rounded-xl bg-gray-50 p-4 text-theme-sm text-gray-500 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">
            RM{p.toFixed(2)} - (RM{pt.toFixed(2)} + RM{t.toFixed(2)}) = RM{bersih.toFixed(2)}
          </div>
        </div>
      </ResultCard>
    </CalculatorGrid>
  );
}
