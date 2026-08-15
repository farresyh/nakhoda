"use client";

import React from "react";
import Button from "@/components/ui/button/Button";
import ComponentCard from "@/components/common/ComponentCard";
import {
  FARAID_HEIR_TYPES,
  FARAID_IMPEDIMENT_DETERMINATION_LABELS,
  FARAID_IMPEDIMENT_TYPE_LABELS,
  FaraidDeceasedGender,
  FaraidHeirImpedimentInput,
  FaraidHeirType,
  FaraidImpedimentDetermination,
  FaraidImpedimentType,
} from "@/lib/api";

const selectClass =
  "h-11 w-full rounded-md border border-gray-300 bg-transparent px-3 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90";

// SLAVERY_LEGACY deliberately not offered — PRD §3.1/§8.4 treat it as
// historical, not a practical modern input, even though the backend enum
// supports it.
const IMPEDIMENT_TYPES: Array<Exclude<FaraidImpedimentType, "SLAVERY_LEGACY">> = ["MURDER", "DIFFERENT_RELIGION", "APOSTASY"];
const IMPEDIMENT_DETERMINATIONS: FaraidImpedimentDetermination[] = ["CONFIRMED_BY_AUTHORITY", "DISPUTED", "UNKNOWN"];

/**
 * docs/adr.md ADR-051, PRD-faraid.md §13. Deliberately separate from
 * FaraidHeirInputGrid's aggregate toggle/counter grid — an impediment
 * applies to a SUB-COUNT of a heir type (e.g. 1 of 2 sons), which the
 * grid's flat Record<type, count> state can't express. Each row here
 * becomes its own heir entry at submit time, appended alongside (not
 * merged into) the grid's own entries — CalculationInput on the backend
 * keeps them separate by construction (heirCounts excludes anything with
 * a declared impediment).
 */
export default function FaraidImpedimentDeclarations({
  deceasedGender,
  rows,
  onChange,
}: {
  deceasedGender: FaraidDeceasedGender;
  rows: FaraidHeirImpedimentInput[];
  onChange: (rows: FaraidHeirImpedimentInput[]) => void;
}) {
  const visibleHeirTypes = FARAID_HEIR_TYPES.filter(
    (h) => (!h.onlyForDeceased || h.onlyForDeceased === deceasedGender) && h.engineSupported !== false
  );

  function addRow() {
    onChange([
      ...rows,
      {
        type: visibleHeirTypes[0].type,
        count: 1,
        impediment_type: "DIFFERENT_RELIGION",
        impediment_determination: "CONFIRMED_BY_AUTHORITY",
      },
    ]);
  }

  function updateRow(index: number, patch: Partial<FaraidHeirImpedimentInput>) {
    onChange(rows.map((r, i) => (i === index ? { ...r, ...patch } : r)));
  }

  function removeRow(index: number) {
    onChange(rows.filter((_, i) => i !== index));
  }

  return (
    <ComponentCard
      title="Halangan Pusaka (Pilihan)"
      desc="Isytiharkan jika mana-mana waris di atas mempunyai halangan pusaka (cth: beza agama, pembunuhan, murtad). Bilangan di sini diasingkan daripada waris lain jenis yang sama di atas — tidak menjejaskan mereka."
    >
      <div className="space-y-3">
        {rows.map((row, i) => (
          <div
            key={i}
            className="grid grid-cols-1 gap-2 rounded-lg border border-gray-200 p-3 sm:grid-cols-5 dark:border-obsidian-outline-variant"
          >
            <select
              className={selectClass}
              value={row.type}
              onChange={(e) => updateRow(i, { type: e.target.value as FaraidHeirType })}
            >
              {visibleHeirTypes.map((h) => (
                <option key={h.type} value={h.type}>
                  {h.label}
                </option>
              ))}
            </select>
            <input
              type="number"
              min="1"
              className="h-11 rounded-md border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
              placeholder="Bilangan"
              value={row.count}
              onChange={(e) => updateRow(i, { count: Math.max(1, parseInt(e.target.value, 10) || 1) })}
            />
            <select
              className={selectClass}
              value={row.impediment_type}
              onChange={(e) => updateRow(i, { impediment_type: e.target.value as FaraidImpedimentType })}
            >
              {IMPEDIMENT_TYPES.map((t) => (
                <option key={t} value={t}>
                  {FARAID_IMPEDIMENT_TYPE_LABELS[t]}
                </option>
              ))}
            </select>
            <select
              className={selectClass}
              value={row.impediment_determination}
              onChange={(e) => updateRow(i, { impediment_determination: e.target.value as FaraidImpedimentDetermination })}
            >
              {IMPEDIMENT_DETERMINATIONS.map((d) => (
                <option key={d} value={d}>
                  {FARAID_IMPEDIMENT_DETERMINATION_LABELS[d]}
                </option>
              ))}
            </select>
            <button
              type="button"
              onClick={() => removeRow(i)}
              className="text-theme-xs font-medium text-error-600 hover:underline dark:text-error-400"
            >
              Padam
            </button>
          </div>
        ))}
        <Button type="button" variant="outline" size="sm" onClick={addRow}>
          + Isytihar Halangan
        </Button>
      </div>
    </ComponentCard>
  );
}
