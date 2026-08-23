"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import Badge from "@/components/ui/badge/Badge";
import FaraidVerifyModal from "./FaraidVerifyModal";
import { ApiError, FaraidCase, listFaraidReviewQueue } from "@/lib/api";

// docs/adr.md ADR-058 — leader-only review surface (backend also enforces
// the leader role, this page is just the UI). Lists every case in the org
// that is eligible for VERIFIED_INTERNAL verification (calculated/
// review_required + locked, review_required first), with the verify action
// inline. A verified case drops off the queue (it's no longer eligible) —
// matched on the client by removing the row.
export default function FaraidReviewQueueManager() {
  const [cases, setCases] = useState<FaraidCase[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      const result = await listFaraidReviewQueue();
      setCases(result.data);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Tidak dapat memuatkan senarai semakan.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  return (
    <div className="space-y-4">
      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      <p className="text-theme-sm text-gray-600 dark:text-obsidian-on-surface-variant">
        Kes yang layak disahkan dalam organisasi anda. Pengesahan menandakan kes sebagai &quot;Disahkan&quot; (VERIFIED_INTERNAL) — semakan manusia sebelum hasil digunakan.
      </p>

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
                Tiada kes menunggu semakan.
              </div>
            }
          >
            <Column
              field="case_number"
              header="No. Kes"
              sortable
              headerClassName={STICKY_FIRST_COL_CLASS}
              bodyClassName={STICKY_FIRST_COL_CLASS}
              body={(c) => (
                <Link
                  href={`/faraid/cases/${c.id}`}
                  className="font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface hover:underline"
                >
                  {c.case_number}
                </Link>
              )}
            />
            <Column
              field="status"
              header="Status"
              sortable
              body={(c) => (
                <Badge size="sm" color={c.status === "review_required" ? "warning" : "success"}>
                  {c.status === "review_required" ? "Perlu Semakan" : "Dikira"}
                </Badge>
              )}
            />
            <Column
              field="owner.name"
              header="Pemilik"
              sortable
              body={(c) => (
                <span className="whitespace-nowrap text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  {c.owner?.name ?? "—"}
                </span>
              )}
            />
            <Column
              header="Tindakan"
              headerClassName={STICKY_LAST_COL_CLASS}
              bodyClassName={STICKY_LAST_COL_CLASS}
              body={(c) => (
                <FaraidVerifyModal
                  faraidCase={c}
                  onVerified={(updated) => setCases((prev) => prev.filter((x) => x.id !== updated.id))}
                />
              )}
            />
          </DataTable>
        )}
      </DataTableContainer>
    </div>
  );
}
