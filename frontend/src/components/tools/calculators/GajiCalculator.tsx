"use client";

import React, { useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Badge from "@/components/ui/badge/Badge";
import CalculatorGrid from "../CalculatorGrid";
import { ResultCard } from "../ResultCard";
import { formatRM } from "../rm";
import { ToolCard } from "../ToolCard";
import { calculateGaji } from "@/lib/tools/gaji";

// docs/adr.md ADR-046 #4 — formula ported from tslagroup.my's
// gaji-calculator.html: bersih = pendapatan - (potongan + tambahan),
// peratus = bersih / pendapatan * 100.
export default function GajiCalculator() {
  const [pendapatan, setPendapatan] = useState("");
  const [potongan, setPotongan] = useState("");
  const [tambahan, setTambahan] = useState("");

  const p = parseFloat(pendapatan) || 0;
  const pt = parseFloat(potongan) || 0;
  const t = parseFloat(tambahan) || 0;
  const { bersih, pct, status } = calculateGaji({ pendapatan: p, potongan: pt, tambahan: t });

  return (
    <CalculatorGrid>
      <ToolCard
        title="Peratus Gaji Calculator"
        description="Kira gaji bersih dan peratus pendapatan selepas potongan."
        formulaTitle="Peratus Gaji Calculator"
        formulaContent={
          <>
            <p>
              <strong>Gaji Bersih</strong> = Pendapatan − (Potongan + Tambahan Potongan)
            </p>
            <p>
              <strong>Peratus Pendapatan</strong> = Gaji Bersih ÷ Pendapatan × 100%
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">Status: ≥40% Layak · &lt;40% Tak Layak.</p>
          </>
        }
      >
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
      </ToolCard>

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
