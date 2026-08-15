"use client";

import React, { useMemo } from "react";
import Checkbox from "@/components/form/input/Checkbox";
import ComponentCard from "@/components/common/ComponentCard";
import { FARAID_HEIR_TYPES, FaraidDeceasedGender, FaraidHeirType } from "@/lib/api";

const GROUP_LABELS: Record<"main" | "alternate" | "secondary", string> = {
  main: "Waris Utama",
  alternate: "Waris Ganti",
  secondary: "Waris Kedua",
};

export function emptyHeirCounts(): Record<FaraidHeirType, number> {
  return Object.fromEntries(FARAID_HEIR_TYPES.map((h) => [h.type, 0])) as Record<FaraidHeirType, number>;
}

/**
 * Shared between 1A's single-scroll-form (FaraidCalculatorForm, ADR-049)
 * and 1B's "Senarai Waris" wizard step (FaraidEstateWizard, ADR-050 #11) —
 * same grouped toggle/counter grid, same Malay labels, same
 * onlyForDeceased visibility rule. Extracted here rather than duplicated
 * once a second caller needed it.
 */
export default function FaraidHeirInputGrid({
  deceasedGender,
  heirCounts,
  onSetCount,
}: {
  deceasedGender: FaraidDeceasedGender;
  heirCounts: Record<FaraidHeirType, number>;
  onSetCount: (type: FaraidHeirType, count: number) => void;
}) {
  const visibleHeirTypes = useMemo(
    () =>
      FARAID_HEIR_TYPES.filter(
        (h) => (!h.onlyForDeceased || h.onlyForDeceased === deceasedGender) && h.engineSupported !== false
      ),
    [deceasedGender]
  );

  return (
    <>
      {(["main", "alternate", "secondary"] as const).map((group) => (
        <ComponentCard key={group} title={GROUP_LABELS[group]}>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            {visibleHeirTypes
              .filter((h) => h.group === group)
              .map((h) => (
                <div
                  key={h.type}
                  className="flex items-center justify-between gap-3 rounded-lg border border-gray-200 px-3 py-2.5 dark:border-obsidian-outline-variant"
                >
                  <span className="text-theme-sm text-gray-700 dark:text-obsidian-on-surface">{h.label}</span>
                  {h.input === "toggle" ? (
                    <Checkbox
                      checked={heirCounts[h.type] > 0}
                      onChange={(checked) => onSetCount(h.type, checked ? 1 : 0)}
                    />
                  ) : (
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => onSetCount(h.type, heirCounts[h.type] - 1)}
                        disabled={heirCounts[h.type] <= 0}
                        className="flex h-7 w-7 items-center justify-center rounded-md border border-gray-300 text-gray-600 disabled:opacity-40 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
                      >
                        −
                      </button>
                      <span className="w-6 text-center font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                        {heirCounts[h.type]}
                      </span>
                      <button
                        type="button"
                        onClick={() => onSetCount(h.type, heirCounts[h.type] + 1)}
                        className="flex h-7 w-7 items-center justify-center rounded-md border border-gray-300 text-gray-600 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant"
                      >
                        +
                      </button>
                    </div>
                  )}
                </div>
              ))}
          </div>
        </ComponentCard>
      ))}
    </>
  );
}
