"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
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
        <Table>
          <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
            <TableRow>
              <TableCell isHeader className={`px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                No. Kes
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                Status
              </TableCell>
              <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                Pemilik
              </TableCell>
              <TableCell isHeader className={`px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                Tindakan
              </TableCell>
            </TableRow>
          </TableHeader>
          <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
            {isLoading && <TableSkeletonRows columns={4} />}
            {!isLoading && cases.length === 0 && (
              <TableRow>
                <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  Tiada kes menunggu semakan.
                </TableCell>
              </TableRow>
            )}
            {cases.map((c) => (
              <TableRow key={c.id}>
                <TableCell className={`px-5 py-4 text-start font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface ${STICKY_FIRST_COL_CLASS}`}>
                  <Link href={`/faraid/cases/${c.id}`} className="hover:underline">
                    {c.case_number}
                  </Link>
                </TableCell>
                <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                  <Badge size="sm" color={c.status === "review_required" ? "warning" : "success"}>
                    {c.status === "review_required" ? "Perlu Semakan" : "Dikira"}
                  </Badge>
                </TableCell>
                <TableCell className="whitespace-nowrap px-5 py-4 text-start text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  {c.owner?.name ?? "—"}
                </TableCell>
                <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_LAST_COL_CLASS}`}>
                  <FaraidVerifyModal
                    faraidCase={c}
                    onVerified={(updated) => setCases((prev) => prev.filter((x) => x.id !== updated.id))}
                  />
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </DataTableContainer>
    </div>
  );
}
