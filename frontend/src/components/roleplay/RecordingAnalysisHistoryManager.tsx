"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { Table, TableBody, TableCell, TableHeader, TableRow } from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Plus, Trash2 } from "lucide-react";
import { ApiError, RecordingAnalysis, deleteRecordingAnalysis, listRecordingAnalyses } from "@/lib/api";

const STATUS_LABEL: Record<RecordingAnalysis["status"], string> = {
  uploaded: "Queued",
  transcribing: "Transcribing…",
  ready_for_review: "Ready to review",
  analyzing: "Analyzing…",
  completed: "Completed",
  failed: "Failed",
};

const STATUS_COLOR: Record<RecordingAnalysis["status"], "light" | "success" | "warning" | "error"> = {
  uploaded: "light",
  transcribing: "warning",
  ready_for_review: "warning",
  analyzing: "warning",
  completed: "success",
  failed: "error",
};

function formatDuration(seconds: number | null): string {
  if (!seconds) return "—";
  const minutes = Math.round(seconds / 60);
  return minutes < 1 ? "<1 min" : `${minutes} min`;
}

/**
 * docs/adr.md ADR-040 #17 — agent-facing only, no leader equivalent
 * anywhere. Same shape as RoleplayHistoryManager (list + status + view), but
 * this table has no cross-agent visibility to filter — every row here is
 * already the requesting agent's own (RecordingAnalysisController enforces
 * this server-side too, not just by omission here).
 */
export default function RecordingAnalysisHistoryManager() {
  const [recordings, setRecordings] = useState<RecordingAnalysis[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [deletingId, setDeletingId] = useState<number | null>(null);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      const result = await listRecordingAnalyses();
      setRecordings(result.data);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load your recordings.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  async function handleDelete(id: number) {
    setDeletingId(id);
    try {
      await deleteRecordingAnalysis(id);
      await refresh();
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to delete this recording.");
    } finally {
      setDeletingId(null);
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-end">
        <Link href="/roleplay/recording-analysis/new">
          <Button size="sm" startIcon={<Plus className="h-4 w-4" />}>
            Analyze a Recording
          </Button>
        </Link>
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      {/* ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
              <TableRow>
                <TableCell isHeader className={`px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                  Recording
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Duration
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Status
                </TableCell>
                <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {isLoading && <TableSkeletonRows columns={4} />}
              {!isLoading && recordings.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No recordings yet — upload a real client-meeting recording to get a coaching breakdown.
                  </TableCell>
                </TableRow>
              )}
              {recordings.map((recording) => (
                <TableRow key={recording.id}>
                  <TableCell className={`px-5 py-4 text-start ${STICKY_FIRST_COL_CLASS}`}>
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                      {recording.label ?? `Recording #${recording.id}`}
                    </span>
                    {recording.status === "completed" && recording.analysis_summary && (
                      <span className="block max-w-md truncate text-gray-500 text-theme-xs dark:text-obsidian-on-surface-variant">
                        {recording.analysis_summary}
                      </span>
                    )}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {formatDuration(recording.duration_seconds)}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={STATUS_COLOR[recording.status]}>
                      {STATUS_LABEL[recording.status]}
                    </Badge>
                  </TableCell>
                  <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_LAST_COL_CLASS}`}>
                    <div className="flex items-center gap-3">
                      <Link
                        href={`/roleplay/recording-analysis/${recording.id}`}
                        className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
                      >
                        View
                      </Link>
                      <button
                        onClick={() => handleDelete(recording.id)}
                        disabled={deletingId === recording.id}
                        aria-label="Delete recording"
                        className="text-error-500 hover:text-error-600 disabled:opacity-50"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </DataTableContainer>
      </div>

      {/* Mobile: stacked cards (default pattern, see MASTER.md §11). */}
      <div className="space-y-3 lg:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-20 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && recordings.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            No recordings yet — upload a real client-meeting recording to get a coaching breakdown.
          </p>
        )}
        {recordings.map((recording) => (
          <div
            key={recording.id}
            className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                  {recording.label ?? `Recording #${recording.id}`}
                </p>
                <p className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  {formatDuration(recording.duration_seconds)}
                </p>
              </div>
              <Badge size="sm" color={STATUS_COLOR[recording.status]}>
                {STATUS_LABEL[recording.status]}
              </Badge>
            </div>
            {recording.status === "completed" && recording.analysis_summary && (
              <p className="mt-2 line-clamp-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                {recording.analysis_summary}
              </p>
            )}
            <div className="mt-3 flex items-center gap-4 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
              <Link
                href={`/roleplay/recording-analysis/${recording.id}`}
                className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
              >
                View
              </Link>
              <button
                onClick={() => handleDelete(recording.id)}
                disabled={deletingId === recording.id}
                aria-label="Delete recording"
                className="inline-flex items-center gap-1 text-theme-xs text-error-500 hover:text-error-600 disabled:opacity-50"
              >
                <Trash2 className="h-3.5 w-3.5" /> Delete
              </button>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
