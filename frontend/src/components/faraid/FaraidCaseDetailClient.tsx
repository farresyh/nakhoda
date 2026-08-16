"use client";

import React, { useEffect, useState } from "react";
import Badge from "@/components/ui/badge/Badge";
import ComponentCard from "@/components/common/ComponentCard";
import FaraidResultView from "./FaraidResultView";
import { ApiError, FARAID_HEIR_TYPE_LABELS, FARAID_IMPEDIMENT_TYPE_LABELS, FaraidCase, getFaraidCase } from "@/lib/api";

const STATUS_LABEL: Record<FaraidCase["status"], string> = {
  draft: "Draf",
  calculated: "Dikira",
  review_required: "Perlu Semakan",
};

/**
 * docs/adr.md ADR-049 — case detail. Reads the *latest* snapshot's
 * result_json (immutable, FaraidCalculationSnapshot never updates) — a case
 * only ever has one snapshot today since slice 1 has no "recalculate" route,
 * but this reads latest rather than assuming index 0 so it stays correct if
 * that changes later without this component needing an edit.
 */
export default function FaraidCaseDetailClient({ caseId }: { caseId: number }) {
  const [faraidCase, setFaraidCase] = useState<FaraidCase | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [isLoading, setIsLoading] = useState(true);

  useEffect(() => {
    getFaraidCase(caseId)
      .then(setFaraidCase)
      .catch((err) => setError(err instanceof ApiError ? err.message : "Tidak dapat memuatkan kes ini."))
      .finally(() => setIsLoading(false));
  }, [caseId]);

  if (isLoading) {
    return <div className="h-40 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />;
  }

  if (error || !faraidCase) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {error ?? "Kes tidak ditemui."}
      </div>
    );
  }

  const latestSnapshot = faraidCase.snapshots?.[faraidCase.snapshots.length - 1] ?? null;

  return (
    <div className="space-y-6">
      <ComponentCard title={faraidCase.case_number}>
        <div className="flex flex-wrap items-center gap-4 text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">
          <span>Jantina si mati: {faraidCase.deceased_gender === "MALE" ? "Lelaki" : "Perempuan"}</span>
          <Badge size="sm" color={faraidCase.status === "calculated" ? "success" : "warning"}>
            {STATUS_LABEL[faraidCase.status]}
          </Badge>
        </div>
        {faraidCase.heirs && faraidCase.heirs.length > 0 && (
          <div className="mt-3 flex flex-wrap gap-2">
            {faraidCase.heirs.map((h) => (
              <span
                key={h.id}
                className="rounded-md bg-gray-100 px-2.5 py-1 text-theme-xs text-gray-600 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant"
              >
                {FARAID_HEIR_TYPE_LABELS[h.heir_type]} × {h.count}
                {h.impediment_type && (
                  <span className="ml-1 font-medium text-error-600 dark:text-error-400">
                    ({FARAID_IMPEDIMENT_TYPE_LABELS[h.impediment_type]})
                  </span>
                )}
              </span>
            ))}
          </div>
        )}
      </ComponentCard>

      {latestSnapshot ? (
        <ComponentCard title="Keputusan">
          <FaraidResultView
            result={latestSnapshot.result_json}
            netEstateStatus={faraidCase.net_estate_status}
            deceasedGender={faraidCase.deceased_gender}
          />
        </ComponentCard>
      ) : (
        <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Tiada keputusan direkodkan untuk kes ini.</p>
      )}
    </div>
  );
}
