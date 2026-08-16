"use client";

import React, { useState } from "react";
import { Link2 } from "lucide-react";
import { ApiError, FaraidCase, createMunasakhatCase } from "@/lib/api";
import { useRouter } from "next/navigation";

// docs/adr.md ADR-061 #9/#10/#24 — the Munasakhat affordance on a case
// detail page. Two parts:
// 1. The chain A → B → C (loaded in both directions by show(), ADR-061 #3),
//    rendered from this node so any point in the chain explains itself.
// 2. A "Munasakhat" button (only on a locked, named, final parent) that
//    creates the child draft for the selected eligible heir and jumps to it.
//    Gated by faraid_settlement/faraid_estate at the route level; the
//    component's props only receive the case when the parent page decided it
//    should render.
export default function FaraidMunasakhatSection({
  faraidCase,
  eligibleNamedHeirs,
  onChildCreated,
}: {
  faraidCase: FaraidCase;
  // Named-mode eligible heir rows from the case's latest snapshot — the
  // people who can be turned into a child case (ADR-061 #9).
  eligibleNamedHeirs: Array<{ id: number; name: string; label: string }>;
  onChildCreated: (child: FaraidCase) => void;
}) {
  const router = useRouter();
  const [selectedHeirId, setSelectedHeirId] = useState<number | "">("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const chain: Array<{ id: number; case_number: string; status: string }> = [];
  if (faraidCase.parent_case) {
    chain.push({ id: faraidCase.parent_case.id, case_number: faraidCase.parent_case.case_number, status: faraidCase.parent_case.status });
  }
  chain.push({ id: faraidCase.id, case_number: faraidCase.case_number, status: faraidCase.status });
  for (const child of faraidCase.child_cases ?? []) {
    chain.push({ id: child.id, case_number: child.case_number, status: child.status });
  }

  const canCreateChild =
    faraidCase.mode === "named" &&
    faraidCase.net_estate_status === "final" &&
    (faraidCase.status === "calculated" || faraidCase.status === "verified_internal") &&
    eligibleNamedHeirs.length > 0;

  async function handleCreate() {
    if (!selectedHeirId) return;
    setIsSubmitting(true);
    setError(null);
    try {
      const child = await createMunasakhatCase(faraidCase.id, selectedHeirId);
      onChildCreated(child);
      router.push(`/faraid/cases/${child.id}`);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Tidak dapat mencipta kes Munasakhat.");
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <span className="flex items-center gap-1.5 font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
          <Link2 size={15} className="text-brand-600 dark:text-brand-400" />
          Rantaian Munasakhat
        </span>
        {chain.map((node, i) => (
          <React.Fragment key={node.id}>
            {i > 0 && <span className="text-gray-400 dark:text-obsidian-on-surface-variant">→</span>}
            <button
              type="button"
              onClick={() => router.push(`/faraid/cases/${node.id}`)}
              className={`rounded-md px-2.5 py-1 text-theme-xs font-semibold transition-colors ${
                node.id === faraidCase.id
                  ? "bg-brand-500 text-white"
                  : "bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container"
              }`}
            >
              {node.case_number}
            </button>
          </React.Fragment>
        ))}
      </div>

      {canCreateChild && (
        <div className="rounded-lg border border-brand-200 bg-brand-50/50 p-3 dark:border-brand-500/20 dark:bg-brand-500/5">
          <p className="text-theme-xs font-medium text-gray-700 dark:text-obsidian-on-surface-variant">
            Seorang waris layak meninggal sebelum harta pusaka ini diagihkan? Cipta kes Munasakhat untuk waris tersebut —
            entitlement beliau menjadi aset kes baharu (INHERITED_ENTITLEMENT).
          </p>
          <div className="mt-2 flex flex-wrap items-center gap-2">
            <select
              value={selectedHeirId}
              onChange={(e) => setSelectedHeirId(e.target.value ? Number(e.target.value) : "")}
              className="rounded-lg border border-gray-200 bg-white px-3 py-2 text-theme-sm text-gray-800 outline-none transition-colors focus:border-brand-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface"
            >
              <option value="">Pilih waris yang meninggal…</option>
              {eligibleNamedHeirs.map((h) => (
                <option key={h.id} value={h.id}>
                  {h.name} ({h.label})
                </option>
              ))}
            </select>
            <button
              type="button"
              onClick={handleCreate}
              disabled={!selectedHeirId || isSubmitting}
              className="rounded-lg bg-brand-500 px-4 py-2 text-theme-sm font-medium text-white transition-colors hover:bg-brand-600 disabled:opacity-50"
            >
              {isSubmitting ? "Mencipta…" : "Cipta Kes Munasakhat"}
            </button>
          </div>
          {error && (
            <p className="mt-2 text-theme-xs text-error-600 dark:text-error-400">{error}</p>
          )}
        </div>
      )}

      {faraidCase.death_sequence > 1 && (
        <p className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
          Kes ini ialah kes Munasakhat peringkat {faraidCase.death_sequence} — pusaka daripada kes induk
          {faraidCase.parent_case ? ` ${faraidCase.parent_case.case_number}` : ""}.
        </p>
      )}
    </div>
  );
}
