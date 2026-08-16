"use client";

import React from "react";
import Button from "@/components/ui/button/Button";
import ComponentCard from "@/components/common/ComponentCard";
import {
  FARAID_ALIVE_AT_DEATH_LABELS,
  FARAID_HEIR_TYPES,
  FARAID_IMPEDIMENT_DETERMINATION_LABELS,
  FARAID_IMPEDIMENT_TYPE_LABELS,
  FARAID_LINEAGE_LABELS,
  FARAID_RELIGION_LABELS,
  FaraidAliveAtDeathStatus,
  FaraidDeceasedGender,
  FaraidHeirType,
  FaraidImpedimentDetermination,
  FaraidImpedimentType,
  FaraidLineageStatus,
  FaraidNamedHeirInput,
  FaraidReligionStatus,
} from "@/lib/api";

const selectClass =
  "h-11 w-full rounded-md border border-gray-300 bg-transparent px-3 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90";

const inputClass =
  "h-11 w-full rounded-md border border-gray-300 bg-transparent px-3 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90";

// SLAVERY_LEGACY deliberately not offered — PRD §3.1/§8.4 treat it as
// historical, not a practical modern input (same as FaraidImpedimentDeclarations).
const IMPEDIMENT_TYPES: Array<Exclude<FaraidImpedimentType, "SLAVERY_LEGACY">> = ["MURDER", "DIFFERENT_RELIGION", "APOSTASY"];
const IMPEDIMENT_DETERMINATIONS: FaraidImpedimentDetermination[] = ["CONFIRMED_BY_AUTHORITY", "DISPUTED", "UNKNOWN"];

/**
 * docs/adr.md ADR-060 #10 — named-mode heir input: one row per individual,
 * carrying that person's own facts (alive_at_death / religion / lineage +
 * optional impediment). In named mode this editor REPLACES the aggregate
 * count grid (FaraidHeirInputGrid) and the separate impediment list
 * (FaraidImpedimentDeclarations) — an impediment is just another fact on
 * the person's row here. Shared between 1A (FaraidCalculatorForm) and 1B
 * (FaraidEstateWizard step 3).
 *
 * Defaults mirror PRD §9's quick-mode assumptions (alive, Muslim, confirmed
 * lineage, no impediment) so a mostly-clean list still computes identically
 * to its aggregate equivalent; the agent only edits the facts that differ.
 */
export default function FaraidNamedHeirEditor({
  deceasedGender,
  rows,
  onChange,
}: {
  deceasedGender: FaraidDeceasedGender;
  rows: FaraidNamedHeirInput[];
  onChange: (rows: FaraidNamedHeirInput[]) => void;
}) {
  const visibleHeirTypes = FARAID_HEIR_TYPES.filter(
    (h) => (!h.onlyForDeceased || h.onlyForDeceased === deceasedGender) && h.engineSupported !== false
  );

  function addRow() {
    onChange([
      ...rows,
      {
        type: visibleHeirTypes[0].type,
        name: "",
        alive_at_death_status: "YES",
        religion_status: "MUSLIM",
        lineage_status: "CONFIRMED",
        impediment_type: null,
        impediment_determination: null,
      },
    ]);
  }

  function updateRow(index: number, patch: Partial<FaraidNamedHeirInput>) {
    onChange(rows.map((r, i) => (i === index ? { ...r, ...patch } : r)));
  }

  function removeRow(index: number) {
    onChange(rows.filter((_, i) => i !== index));
  }

  return (
    <ComponentCard
      title="Senarai Waris (Bernama)"
      desc="Setiap waris direkod sebagai individu dengan fakta sendiri. Nama pilihan — fakta (agama, nasab, hidup) yang menentukan hak warisan."
    >
      <div className="space-y-3">
        {rows.map((row, i) => (
          <div
            key={i}
            className="space-y-2 rounded-lg border border-gray-200 p-3 dark:border-obsidian-outline-variant"
          >
            <div className="grid grid-cols-1 gap-2 sm:grid-cols-6">
              <input
                className={inputClass}
                placeholder="Nama (pilihan)"
                value={row.name ?? ""}
                onChange={(e) => updateRow(i, { name: e.target.value })}
              />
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
              <select
                className={selectClass}
                value={row.alive_at_death_status}
                onChange={(e) => updateRow(i, { alive_at_death_status: e.target.value as FaraidAliveAtDeathStatus })}
              >
                {(Object.keys(FARAID_ALIVE_AT_DEATH_LABELS) as FaraidAliveAtDeathStatus[]).map((s) => (
                  <option key={s} value={s}>
                    Hidup: {FARAID_ALIVE_AT_DEATH_LABELS[s]}
                  </option>
                ))}
              </select>
              <select
                className={selectClass}
                value={row.religion_status}
                onChange={(e) => updateRow(i, { religion_status: e.target.value as FaraidReligionStatus })}
              >
                {(Object.keys(FARAID_RELIGION_LABELS) as FaraidReligionStatus[]).map((s) => (
                  <option key={s} value={s}>
                    Agama: {FARAID_RELIGION_LABELS[s]}
                  </option>
                ))}
              </select>
              <select
                className={selectClass}
                value={row.lineage_status}
                onChange={(e) => updateRow(i, { lineage_status: e.target.value as FaraidLineageStatus })}
              >
                {(Object.keys(FARAID_LINEAGE_LABELS) as FaraidLineageStatus[]).map((s) => (
                  <option key={s} value={s}>
                    Nasab: {FARAID_LINEAGE_LABELS[s]}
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
            {row.impediment_determination ? (
              <div className="grid grid-cols-1 gap-2 sm:grid-cols-4">
                <span className="flex items-center text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  Halangan Pusaka:
                </span>
                <select
                  className={selectClass}
                  value={row.impediment_type ?? "DIFFERENT_RELIGION"}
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
                  value={row.impediment_determination ?? "CONFIRMED_BY_AUTHORITY"}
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
                  onClick={() => updateRow(i, { impediment_type: null, impediment_determination: null })}
                  className="text-theme-xs font-medium text-gray-500 hover:underline dark:text-obsidian-on-surface-variant"
                >
                  Buang
                </button>
              </div>
            ) : (
              <button
                type="button"
                onClick={() =>
                  updateRow(i, {
                    impediment_type: "DIFFERENT_RELIGION",
                    impediment_determination: "CONFIRMED_BY_AUTHORITY",
                  })
                }
                className="text-theme-xs font-medium text-brand-800 hover:underline dark:text-brand-500"
              >
                + Isytihar halangan pusaka
              </button>
            )}
          </div>
        ))}
        <Button type="button" variant="outline" size="sm" onClick={addRow}>
          + Tambah Waris
        </Button>
      </div>
    </ComponentCard>
  );
}
