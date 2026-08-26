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
import FaraidNamedHeirEditor from "./FaraidNamedHeirEditor";
import {
  ApiError,
  FARAID_HEIR_TYPES,
  FaraidCalculateInput,
  FaraidCalculationResult,
  FaraidCaseHeirRow,
  FaraidDeceasedGender,
  FaraidHeirImpedimentInput,
  FaraidHeirType,
  FaraidNamedHeirInput,
  calculateFaraidCase,
} from "@/lib/api";

/**
 * docs/adr.md ADR-049 #5/#6/#9 + ADR-060. One scrollable form grouped into
 * sections (not a literal multi-page wizard like DAME Strategy's client-side
 * calculator, ADR-046 — Faraid persists server-side per submission, so a
 * multi-page wizard would need its own draft-state design ADR-049 never
 * scoped). Two input modes (ADR-060 #2/#10), toggled by the agent at the
 * top: quick (aggregate counts, the default — zero behaviour change) or
 * named (per-individual with person-level facts).
 */
export default function FaraidCalculatorForm() {
  const router = useRouter();
  const [deceasedGender, setDeceasedGender] = useState<FaraidDeceasedGender>("MALE");
  const [mode, setMode] = useState<"quick" | "named">("quick");
  const [heirCounts, setHeirCounts] = useState<Record<FaraidHeirType, number>>(emptyHeirCounts());
  const [impedimentRows, setImpedimentRows] = useState<FaraidHeirImpedimentInput[]>([]);
  const [namedHeirs, setNamedHeirs] = useState<FaraidNamedHeirInput[]>([]);
  const [netEstateRm, setNetEstateRm] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<FaraidCalculationResult | null>(null);
  const [caseNumber, setCaseNumber] = useState<string | null>(null);
  // docs/adr.md ADR-063 — the calculate response carries the persisted
  // case (with heir rows + mode); passing them to FaraidResultView lets the
  // quick-mode grouped result (e.g. 3 sons sharing one row) split per
  // individual here exactly like the case-detail view does.
  const [caseHeirs, setCaseHeirs] = useState<FaraidCaseHeirRow[] | undefined>(undefined);
  const [caseMode, setCaseMode] = useState<"quick" | "named" | undefined>(undefined);

  function setCount(type: FaraidHeirType, count: number) {
    setHeirCounts((prev) => ({ ...prev, [type]: Math.max(0, count) }));
  }

  function reset() {
    setDeceasedGender("MALE");
    setMode("quick");
    setHeirCounts(emptyHeirCounts());
    setImpedimentRows([]);
    setNamedHeirs([]);
    setNetEstateRm("");
    setResult(null);
    setCaseNumber(null);
    setCaseHeirs(undefined);
    setCaseMode(undefined);
    setError(null);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);

    const netEstateSen = netEstateRm.trim() === "" ? null : Math.round(parseFloat(netEstateRm) * 100);
    if (netEstateSen !== null && (Number.isNaN(netEstateSen) || netEstateSen < 0)) {
      setError("Jumlah harta bersih tidak sah.");
      return;
    }

    let payload: FaraidCalculateInput;

    if (mode === "named") {
      const named = namedHeirs.map((r) => ({ ...r, name: r.name?.trim() ? r.name : null }));
      if (named.length === 0) {
        setError("Tambah sekurang-kurangnya seorang waris.");
        return;
      }
      payload = {
        deceased_gender: deceasedGender,
        named_heirs: named,
        net_estate_sen: netEstateSen,
      };
    } else {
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
      payload = {
        deceased_gender: deceasedGender,
        heirs,
        net_estate_sen: netEstateSen,
      };
    }

    setIsSubmitting(true);
    setResult(null);
    setCaseNumber(null);
    try {
      const response = await calculateFaraidCase(payload);
      setResult(response.result);
      setCaseNumber(response.case.case_number);
      setCaseHeirs(response.case.heirs);
      setCaseMode(response.case.mode);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat mengira faraid buat masa ini.");
    } finally {
      setIsSubmitting(false);
    }
  }

  const modeToggle = (
    <div className="inline-flex rounded-lg bg-gray-100 p-0.5 dark:bg-obsidian-surface-container">
      {(["quick", "named"] as const).map((m) => (
        <button
          key={m}
          type="button"
          onClick={() => setMode(m)}
          className={`rounded-md px-3 py-1.5 text-theme-xs font-bold transition-colors ${
            mode === m
              ? "bg-white text-brand-800 shadow-sm dark:bg-obsidian-surface-container-high dark:text-brand-400"
              : "text-gray-500 hover:text-gray-700 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface"
          }`}
        >
          {m === "quick" ? "Pantas" : "Bernama"}
        </button>
      ))}
    </div>
  );

  return (
    <div className="space-y-6">
      <form onSubmit={handleSubmit} className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
            {mode === "quick"
              ? "Mod Pantas: masukkan jenis dan bilangan waris — andaian lalai (hidup, Muslim, nasab sah, tiada halangan)."
              : "Mod Bernama: setiap waris direkod sebagai individu dengan fakta sendiri. Fakta dipertikaikan/unknown → kes jadi Perlu Semakan Manual."}
          </p>
          {modeToggle}
        </div>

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

        {mode === "named" ? (
          <FaraidNamedHeirEditor deceasedGender={deceasedGender} rows={namedHeirs} onChange={setNamedHeirs} />
        ) : (
          <>
            <FaraidHeirInputGrid deceasedGender={deceasedGender} heirCounts={heirCounts} onSetCount={setCount} />

            <FaraidImpedimentDeclarations deceasedGender={deceasedGender} rows={impedimentRows} onChange={setImpedimentRows} />
          </>
        )}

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
          <FaraidResultView result={result} deceasedGender={deceasedGender} caseHeirs={caseHeirs} mode={caseMode} />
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
