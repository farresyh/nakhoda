"use client";

import React, { useState } from "react";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import { Share2, Shield, Wallet } from "lucide-react";
import Badge from "@/components/ui/badge/Badge";
import FormulaInfo from "../FormulaInfo";
import { LIFE_FIRST_DATA } from "./lifeFirstData";

function shareWhatsApp(year: string, hibah: string, benefit: string, price: string) {
  const text = `TSLA life First\n\nTahun Lahir: ${year}\n\nHibah: ${hibah}\nCash Benefit: ${benefit}\nSumbangan: ${price} sebulan\n\nHubungi saya untuk maklumat lanjut.`;
  window.open("https://wa.me/?text=" + encodeURIComponent(text), "_blank");
}

// docs/adr.md ADR-046 #4 — verbatim rate-table lookup from price-checker.html
// ("Life First", Female Quotation Lookup by year of birth).
export default function LifeFirstCalculator() {
  const [year, setYear] = useState("");
  const plans = LIFE_FIRST_DATA[Number(year)];

  return (
    <div className="space-y-6">
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-1 flex items-center justify-between">
          <h4 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Life First</h4>
          <FormulaInfo title="Life First">
            <p>Carian terus dari jadual kadar rasmi (Female), ikut tahun lahir — tiada kiraan, sekadar lookup.</p>
            <p>
              <strong>Cash Benefit</strong> = faktor dalam kurungan (contoh &quot;1.5&quot;) × RM1,000.
            </p>
            <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">Jadual rate hanya cover tahun lahir 1967–1994.</p>
          </FormulaInfo>
        </div>
        <Label htmlFor="lf-year">Cari Tahun Lahir</Label>
        <Input id="lf-year" type="number" placeholder="Cari tahun lahir dari 1967 - 1994" value={year} onChange={(e) => setYear(e.target.value)} />
        <div className="mt-3">
          <Badge color="primary">Female Quotation Lookup</Badge>
        </div>
      </div>

      {!year ? (
        <div className="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-400 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-outline">
          Cari tahun lahir untuk lihat kelayakan pelan
        </div>
      ) : !plans ? (
        <div className="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-400 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-outline">
          Tiada data dijumpai
        </div>
      ) : (
        <>
          <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
            <div className="text-lg font-bold text-gray-800 dark:text-obsidian-on-surface">{year} Female</div>
            <div className="mt-1 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">{plans.length} Kelayakan Pelan</div>
          </div>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {plans.map(([rawLabel, price], i) => {
              const match = rawLabel.match(/\((.*?)\)/);
              const benefit = match ? "RM" + (parseFloat(match[1]) * 1000).toLocaleString() : "-";
              const hibah = rawLabel.replace(/\s*\(.*?\)/, "");
              return (
                <div key={i} className="rounded-2xl border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
                  <div className="flex items-center gap-1.5 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                    <Shield size={14} /> Hibah
                  </div>
                  <div className="mt-1 text-2xl font-black text-gray-800 dark:text-obsidian-on-surface">{hibah}</div>
                  <div className="mt-3 flex items-center gap-1.5 rounded-xl bg-brand-50 p-3 font-bold text-brand-800 dark:text-brand-500 dark:bg-brand-500/10">
                    <Wallet size={16} /> Cash Benefit {benefit}
                  </div>
                  <div className="mt-4 text-2xl font-black text-brand-800 dark:text-brand-500">{price}</div>
                  <div className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Sebulan</div>
                  <button
                    type="button"
                    onClick={() => shareWhatsApp(year, hibah, benefit, price)}
                    className="mt-3 flex w-full items-center justify-center gap-2 rounded-xl bg-success-500 px-3 py-3 font-bold text-white"
                  >
                    <Share2 size={16} /> Share WhatsApp
                  </button>
                </div>
              );
            })}
          </div>
        </>
      )}
    </div>
  );
}
