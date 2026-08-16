"use client";

import React, { useState } from "react";
import { useRouter } from "next/navigation";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Button from "@/components/ui/button/Button";
import ComponentCard from "@/components/common/ComponentCard";
import FaraidResultView from "./FaraidResultView";
import FaraidHeirInputGrid, { emptyHeirCounts } from "./FaraidHeirInputGrid";
import FaraidImpedimentDeclarations from "./FaraidImpedimentDeclarations";
import {
  ApiError,
  FARAID_HEIR_TYPES,
  FaraidCalculateInput,
  FaraidCalculationResult,
  FaraidDeceasedGender,
  FaraidHeirImpedimentInput,
  FaraidHeirType,
  calculateFaraidCase,
} from "@/lib/api";

/**
 * docs/adr.md ADR-049 #5/#6/#9. One scrollable form grouped into sections
 * (not a literal multi-page wizard like DAME Strategy's client-side
 * calculator, ADR-046 — Faraid persists server-side per submission, so a
 * multi-page wizard would need its own draft-state design ADR-049 never
 * scoped). Aggregate-count only — no named-person fields (ADR-049 #9).
 */
export default function FaraidCalculatorForm() {
  const router = useRouter();
  const [deceasedGender, setDeceasedGender] = useState<FaraidDeceasedGender>("MALE");
  const [heirCounts, setHeirCounts] = useState<Record<FaraidHeirType, number>>(emptyHeirCounts());
  const [impedimentRows, setImpedimentRows] = useState<FaraidHeirImpedimentInput[]>([]);
  const [netEstateRm, setNetEstateRm] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<FaraidCalculationResult | null>(null);
  const [caseNumber, setCaseNumber] = useState<string | null>(null);

  function setCount(type: FaraidHeirType, count: number) {
    setHeirCounts((prev) => ({ ...prev, [type]: Math.max(0, count) }));
  }

  function reset() {
    setDeceasedGender("MALE");
    setHeirCounts(emptyHeirCounts());
    setImpedimentRows([]);
    setNetEstateRm("");
    setResult(null);
    setCaseNumber(null);
    setError(null);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);

    const heirs: FaraidCalculateInput["heirs"] = [
      ...FARAID_HEIR_TYPES.filter((h) => !h.onlyForDeceased || h.onlyForDeceased === deceasedGender)
        .map((h) => ({ type: h.type, count: heirCounts[h.type] }))
        .filter((h) => h.count > 0),
      ...impedimentRows,
    ];

    if (heirs.length === 0) {
      setError("Pilih sekurang-kurangnya seorang waris.");
      return;
    }

    const netEstateSen = netEstateRm.trim() === "" ? null : Math.round(parseFloat(netEstateRm) * 100);
    if (netEstateSen !== null && (Number.isNaN(netEstateSen) || netEstateSen < 0)) {
      setError("Jumlah harta bersih tidak sah.");
      return;
    }

    setIsSubmitting(true);
    setResult(null);
    setCaseNumber(null);
    try {
      const response = await calculateFaraidCase({ deceased_gender: deceasedGender, heirs, net_estate_sen: netEstateSen });
      setResult(response.result);
      setCaseNumber(response.case.case_number);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat mengira faraid buat masa ini.");
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="space-y-6">
      <form onSubmit={handleSubmit} className="space-y-6">
        <ComponentCard title="Si Mati" desc="Jantina si mati menentukan waris mana yang relevan (Suami/Isteri).">
          <div className="flex gap-4">
            {(["MALE", "FEMALE"] as const).map((gender) => (
              <label key={gender} className="flex cursor-pointer items-center gap-2">
                <input
                  type="radio"
                  name="deceased_gender"
                  checked={deceasedGender === gender}
                  onChange={() => setDeceasedGender(gender)}
                  className="h-4 w-4 accent-brand-500"
                />
                <span className="text-theme-sm text-gray-700 dark:text-obsidian-on-surface">
                  {gender === "MALE" ? "Lelaki" : "Perempuan"}
                </span>
              </label>
            ))}
          </div>
        </ComponentCard>

        <FaraidHeirInputGrid deceasedGender={deceasedGender} heirCounts={heirCounts} onSetCount={setCount} />

        <FaraidImpedimentDeclarations deceasedGender={deceasedGender} rows={impedimentRows} onChange={setImpedimentRows} />

        <ComponentCard title="Harta Pusaka Bersih (Pilihan)" desc="Kosongkan jika hanya nak lihat pecahan (fraction) dan peratus sahaja, tanpa jumlah RM.">
          <div>
            <Label htmlFor="net_estate_rm">Jumlah Bersih (RM)</Label>
            <Input
              id="net_estate_rm"
              type="number"
              min="0"
              step={0.01}
              value={netEstateRm}
              onChange={(e) => setNetEstateRm(e.target.value)}
              placeholder="cth: 60000.00"
            />
          </div>
        </ComponentCard>

        {error && (
          <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
            {error}
          </div>
        )}

        <div className="flex items-center gap-3">
          <Button type="submit" disabled={isSubmitting}>
            {isSubmitting ? "Mengira..." : "Kira Faraid"}
          </Button>
          {result && (
            <Button type="button" variant="outline" onClick={reset}>
              Kiraan Baharu
            </Button>
          )}
        </div>
      </form>

      {result && (
        <ComponentCard
          title={`Keputusan${caseNumber ? ` — ${caseNumber}` : ""}`}
          desc={caseNumber ? "Kes ini telah disimpan di bawah Cases." : undefined}
        >
          <FaraidResultView result={result} deceasedGender={deceasedGender} />
          {caseNumber && (
            <div className="mt-4">
              <button
                type="button"
                onClick={() => router.push("/faraid/cases")}
                className="text-theme-sm font-medium text-brand-800 hover:underline dark:text-brand-500"
              >
                Lihat semua kes →
              </button>
            </div>
          )}
        </ComponentCard>
      )}
    </div>
  );
}
