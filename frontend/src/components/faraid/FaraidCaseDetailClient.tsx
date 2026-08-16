"use client";

import React, { useEffect, useState } from "react";
import Badge from "@/components/ui/badge/Badge";
import ComponentCard from "@/components/common/ComponentCard";
import FaraidResultView from "./FaraidResultView";
import FaraidVerifyModal from "./FaraidVerifyModal";
import {
  ApiError,
  FARAID_ALIVE_AT_DEATH_LABELS,
  FARAID_HEIR_TYPE_LABELS,
  FARAID_IMPEDIMENT_TYPE_LABELS,
  FARAID_LINEAGE_LABELS,
  FARAID_RELIGION_LABELS,
  FaraidCase,
  getFaraidCase,
} from "@/lib/api";
import { useAuth } from "@/context/AuthContext";

const STATUS_LABEL: Record<FaraidCase["status"], string> = {
  draft: "Draf",
  calculated: "Dikira",
  review_required: "Perlu Semakan",
  // docs/adr.md ADR-058 — a leader attested the case (VERIFIED_INTERNAL).
  verified_internal: "Disahkan",
};

const STATUS_COLOR: Record<FaraidCase["status"], "success" | "warning" | "light" | "info"> = {
  draft: "light",
  calculated: "success",
  review_required: "warning",
  verified_internal: "info",
};

/**
 * docs/adr.md ADR-049 — case detail. Reads the *latest* snapshot's
 * result_json (immutable, FaraidCalculationSnapshot never updates) — a case
 * only ever has one snapshot today since slice 1 has no "recalculate" route,
 * but this reads latest rather than assuming index 0 so it stays correct if
 * that changes later without this component needing an edit.
 */
export default function FaraidCaseDetailClient({ caseId }: { caseId: number }) {
  const { user } = useAuth();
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

  // docs/adr.md ADR-058 — "Sahkan" affordance only for leaders on eligible
  // (locked) cases. A case whose status is calculated/review_required always
  // has a snapshot, so no separate isLocked check is needed here.
  const canVerify = user?.role === "leader" && (faraidCase.status === "calculated" || faraidCase.status === "review_required");

  return (
    <div className="space-y-6">
      <ComponentCard title={faraidCase.case_number}>
        <div className="flex flex-wrap items-center gap-4 text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">
          <span>Jantina si mati: {faraidCase.deceased_gender === "MALE" ? "Lelaki" : "Perempuan"}</span>
          <Badge size="sm" color={STATUS_COLOR[faraidCase.status]}>
            {STATUS_LABEL[faraidCase.status]}
          </Badge>
          {faraidCase.status === "verified_internal" && faraidCase.reviewed_by_name && (
            <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              Disahkan oleh {faraidCase.reviewed_by_name}
              {faraidCase.reviewed_at && ` • ${new Date(faraidCase.reviewed_at).toLocaleDateString("ms-MY", { day: "2-digit", month: "short", year: "numeric" })}`}
            </span>
          )}
          {canVerify && (
            <FaraidVerifyModal
              faraidCase={faraidCase}
              onVerified={(updated) => setFaraidCase(updated)}
            />
          )}
        </div>
        {faraidCase.status === "verified_internal" && faraidCase.review_note && (
          <p className="mt-3 rounded-lg border border-info-500/30 bg-blue-light-50 px-3 py-2 text-theme-sm text-gray-600 dark:bg-blue-light-500/10 dark:text-obsidian-on-surface-variant">
            <span className="font-medium">Nota semakan:</span> {faraidCase.review_note}
          </p>
        )}
        {faraidCase.heirs && faraidCase.heirs.length > 0 && (
          <div className="mt-3 flex flex-wrap gap-2">
            {faraidCase.heirs.map((h) => (
              <span
                key={h.id}
                className="rounded-md bg-gray-100 px-2.5 py-1 text-theme-xs text-gray-600 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant"
              >
                {/* docs/adr.md ADR-060 #6/#14 — named-person rows show the
                    name + raw facts here (the input/semakan view), per
                    ADR-060 #14; quick rows stay count-based. */}
                {h.person_name
                  ? `${h.person_name} (${FARAID_HEIR_TYPE_LABELS[h.heir_type]})`
                  : `${FARAID_HEIR_TYPE_LABELS[h.heir_type]} × ${h.count}`}
                {h.person_name && (
                  <>
                    {h.alive_at_death_status && <span className="ml-1">· {FARAID_ALIVE_AT_DEATH_LABELS[h.alive_at_death_status]}</span>}
                    {h.religion_status && <span className="ml-1">· {FARAID_RELIGION_LABELS[h.religion_status]}</span>}
                    {h.lineage_status && <span className="ml-1">· {FARAID_LINEAGE_LABELS[h.lineage_status]}</span>}
                  </>
                )}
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
