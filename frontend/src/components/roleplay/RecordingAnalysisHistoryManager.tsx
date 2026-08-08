"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { Table, TableBody, TableCell, TableHeader, TableRow } from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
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

      <div className="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/[0.05] dark:bg-white/[0.03]">
        <div className="max-w-full overflow-x-auto">
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-white/[0.05]">
              <TableRow>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Recording
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Duration
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-white/[0.05]">
              {isLoading && <TableSkeletonRows columns={4} />}
              {!isLoading && recordings.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">
                    No recordings yet — upload a real client-meeting recording to get a coaching breakdown.
                  </TableCell>
                </TableRow>
              )}
              {recordings.map((recording) => (
                <TableRow key={recording.id}>
                  <TableCell className="px-5 py-4 text-start">
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-white/90">
                      {recording.label ?? `Recording #${recording.id}`}
                    </span>
                    {recording.status === "completed" && recording.analysis_summary && (
                      <span className="block max-w-md truncate text-gray-500 text-theme-xs dark:text-gray-400">
                        {recording.analysis_summary}
                      </span>
                    )}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-gray-500 text-theme-sm dark:text-gray-400">
                    {formatDuration(recording.duration_seconds)}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={STATUS_COLOR[recording.status]}>
                      {STATUS_LABEL[recording.status]}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <div className="flex items-center gap-3">
                      <Link
                        href={`/roleplay/recording-analysis/${recording.id}`}
                        className="text-theme-xs font-medium text-brand-500 hover:underline"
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
        </div>
      </div>
    </div>
  );
}
