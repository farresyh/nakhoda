"use client";

import React, { Suspense } from "react";
import dynamic from "next/dynamic";
import { useAuth } from "@/context/AuthContext";
import { calculatorView } from "@/lib/tools/majesticAcpAccess";
import { useRouter, useSearchParams } from "next/navigation";
import LifeFirstCalculator from "./calculators/LifeFirstCalculator";
import GajiCalculator from "./calculators/GajiCalculator";
import CashValueCalculator from "./calculators/CashValueCalculator";
import TaxReliefCalculator from "./calculators/TaxReliefCalculator";
import BscCalculator from "./calculators/BscCalculator";
import HibahCalculator from "./calculators/HibahCalculator";
import DameStrategyCalculator from "./calculators/DameStrategyCalculator";
import FamilySurvivalCalculator from "./calculators/FamilySurvivalCalculator";
import EstateCostCalculator from "./calculators/EstateCostCalculator";

const MajesticAcpSchedule = dynamic(() => import("./calculators/MajesticAcpSchedule"));

type CalcItem = { key: string; label: string; Component: React.ComponentType };
type Category = { key: string; label: string; items: CalcItem[] };

// docs/adr.md ADR-046 #5 — grouped exactly like tslagroup.my's own nav
// (AE Tools / AE Plan), not a flat 14-pill row.
const CATEGORIES: Category[] = [
  {
    key: "ae_tools",
    label: "AE Tools",
    items: [
      { key: "life_first", label: "Life First", Component: LifeFirstCalculator },
      { key: "gaji", label: "Gaji Calculator", Component: GajiCalculator },
      { key: "cash_value", label: "Cash Value Calculator", Component: CashValueCalculator },
      { key: "tax_relief", label: "Pelepasan Cukai", Component: TaxReliefCalculator },
    ],
  },
  {
    key: "ae_plan",
    label: "AE Plan",
    items: [
      { key: "bsc", label: "BSC Calculator", Component: BscCalculator },
      { key: "hibah", label: "Hibah Calculator", Component: HibahCalculator },
      { key: "dame", label: "DAME Strategy", Component: DameStrategyCalculator },
      { key: "family_survival", label: "Tempoh Survival Keluarga", Component: FamilySurvivalCalculator },
      { key: "estate_cost", label: "Kos Pengurusan Pusaka", Component: EstateCostCalculator },
    ],
  },
];

// Keep the same category list for both rendering and URL resolution.
const ACP_ITEM: CalcItem = { key: "majestic_acp", label: "Jadual Anggaran ACP", Component: MajesticAcpSchedule };
const ACP_ONLY: Category[] = [{ key: "ae_plan", label: "AE Plan", items: [ACP_ITEM] }];
const CATEGORIES_WITH_ACP = CATEGORIES.map(category => category.key === "ae_plan"
  ? { ...category, items: [...category.items, ACP_ITEM] }
  : category);

function findItem(categories: Category[], calcKey: string | null): { category: Category; item: CalcItem } {
  for (const category of categories) {
    const item = category.items.find((i) => i.key === calcKey);
    if (item) return { category, item };
  }
  return { category: categories[0], item: categories[0].items[0] };
}

function ToolsClientInner() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const { user } = useAuth();
  const requested = searchParams.get("calc");
  const view = calculatorView(user, requested);
  if (view === "checking") return null;
  if (view === "acp-unavailable") {
    return <p role="status" className="rounded-xl border p-4">Jadual Anggaran ACP tidak tersedia untuk akaun ini.</p>;
  }
  const categories = view === "legacy" ? CATEGORIES : view === "suite-acp" ? CATEGORIES_WITH_ACP : ACP_ONLY;
  const { category, item } = findItem(categories, requested);

  function selectCalc(key: string) {
    router.replace(`/tools?calc=${key}`, { scroll: false });
  }

  function selectCategory(key: string) {
    const next = categories.find((c) => c.key === key);
    if (next) selectCalc(next.items[0].key);
  }

  return (
    <div className="space-y-5">
      {/* Category selector — desktop pills, mobile native <select> (ADR-046 #5) */}
      <div className="hidden gap-2 sm:flex">
        {categories.map((c) => (
          <button
            key={c.key}
            type="button"
            onClick={() => selectCategory(c.key)}
            className={`rounded-lg px-4 py-2 text-theme-sm font-bold transition ${
              c.key === category.key
                ? "bg-brand-500 text-brand-950"
                : "bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
            }`}
          >
            {c.label}
          </button>
        ))}
      </div>
      <select
        className="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-theme-sm sm:hidden dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
        aria-label="Calculator category"
        value={category.key}
        onChange={(e) => selectCategory(e.target.value)}
      >
        {categories.map((c) => (
          <option key={c.key} value={c.key}>
            {c.label}
          </option>
        ))}
      </select>

      {/* Calculator selector within category */}
      <div className="hidden flex-wrap gap-2 sm:flex">
        {category.items.map((i) => (
          <button
            key={i.key}
            type="button"
            onClick={() => selectCalc(i.key)}
            className={`rounded-lg px-3.5 py-2 text-theme-sm font-medium transition ${
              i.key === item.key
                ? "bg-gray-800 text-white dark:bg-obsidian-surface-container-highest dark:text-obsidian-on-surface"
                : "bg-gray-50 text-gray-600 hover:bg-gray-100 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
            }`}
          >
            {i.label}
          </button>
        ))}
      </div>
      <select
        className="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-theme-sm sm:hidden dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
        aria-label="Calculator"
        value={item.key}
        onChange={(e) => selectCalc(e.target.value)}
      >
        {category.items.map((i) => (
          <option key={i.key} value={i.key}>
            {i.label}
          </option>
        ))}
      </select>

      <item.Component />
    </div>
  );
}

export default function ToolsClient() {
  return (
    <Suspense fallback={null}>
      <ToolsClientInner />
    </Suspense>
  );
}
