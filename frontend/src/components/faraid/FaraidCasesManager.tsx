"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import Badge from "@/components/ui/badge/Badge";
import { ApiError, FaraidCase, deleteFaraidCase, listFaraidCases } from "@/lib/api";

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
  // info (blue) deliberately distinct from calculated's success (green) —
  // verification is a step above "computed".
  verified_internal: "info",
};

function formatDate(iso: string): string {
  return new Date(iso).toLocaleDateString("ms-MY", { day: "2-digit", month: "short", year: "numeric" });
}

/**
 * docs/adr.md ADR-049 — "Cases" list, owner-scoped by the backend
 * (FaraidController::index() filters owner_id, not just organization_id) so
 * this list is already just "my cases", no client-side filter needed.
 */
export default function FaraidCasesManager() {
  const [cases, setCases] = useState<FaraidCase[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [deletingId, setDeletingId] = useState<number | null>(null);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      const result = await listFaraidCases();
      setCases(result.data);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Tidak dapat memuatkan senarai kes.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  async function handleDelete(id: number) {
    if (!confirm("Padam kes ini? Tindakan ini tidak boleh diundur.")) return;
    setDeletingId(id);
    try {
      await deleteFaraidCase(id);
      setCases((prev) => prev.filter((c) => c.id !== id));
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Tidak dapat memadam kes ini.");
    } finally {
      setDeletingId(null);
    }
  }

  return (
    <div className="space-y-4">
      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      {/* ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          {isLoading ? (
            <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {Array.from({ length: 4 }).map((_, i) => (
                <div key={i} className="flex gap-5 px-5 py-4">
                  {Array.from({ length: 4 }).map((__, j) => (
                    <div
                      key={j}
                      className="h-4 animate-pulse flex-1 rounded bg-gray-200 dark:bg-white/[0.06]"
                      style={{ flexBasis: j === 0 ? "40%" : "15%" }}
                    />
                  ))}
                </div>
              ))}
            </div>
          ) : (
            <DataTable
              value={cases}
              paginator
              rows={10}
              rowsPerPageOptions={[10, 25, 50]}
              emptyMessage={
                <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  Tiada kes lagi — mulakan satu dari New Calculation.
                </div>
              }
            >
              <Column
                field="case_number"
                header="No. Kes"
                sortable
                headerClassName={STICKY_FIRST_COL_CLASS}
                bodyClassName={STICKY_FIRST_COL_CLASS}
                body={(c: FaraidCase) => (
                  <span className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                    {c.case_number}
                  </span>
                )}
              />
              <Column
                field="status"
                header="Status"
                sortable
                body={(c: FaraidCase) => (
                  <Badge size="sm" color={STATUS_COLOR[c.status]}>{STATUS_LABEL[c.status]}</Badge>
                )}
              />
              <Column
                field="created_at"
                header="Tarikh"
                sortable
                body={(c: FaraidCase) => (
                  <span className="whitespace-nowrap text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {formatDate(c.created_at)}
                  </span>
                )}
              />
              <Column
                header="Tindakan"
                headerClassName={STICKY_LAST_COL_CLASS}
                bodyClassName={STICKY_LAST_COL_CLASS}
                body={(c: FaraidCase) => (
                  <div className="flex items-center gap-3">
                    <Link href={`/faraid/cases/${c.id}`} className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
                      Lihat
                    </Link>
                    <button
                      onClick={() => handleDelete(c.id)}
                      disabled={deletingId === c.id}
                      className="text-theme-xs font-medium text-error-600 hover:underline disabled:opacity-50 dark:text-error-400"
                    >
                      Padam
                    </button>
                  </div>
                )}
              />
            </DataTable>
          )}
        </DataTableContainer>
      </div>

      <div className="space-y-3 lg:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-20 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && cases.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            Tiada kes lagi — mulakan satu dari New Calculation.
          </p>
        )}
        {cases.map((c) => (
          <div key={c.id} className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
            <div className="flex items-start justify-between gap-3">
              <div>
                <p className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{c.case_number}</p>
                <p className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{formatDate(c.created_at)}</p>
              </div>
              <Badge size="sm" color={STATUS_COLOR[c.status]}>{STATUS_LABEL[c.status]}</Badge>
            </div>
            <div className="mt-3 flex items-center gap-4 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
              <Link href={`/faraid/cases/${c.id}`} className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
                Lihat
              </Link>
              <button
                onClick={() => handleDelete(c.id)}
                disabled={deletingId === c.id}
                className="text-theme-xs font-medium text-error-600 hover:underline disabled:opacity-50 dark:text-error-400"
              >
                Padam
              </button>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
