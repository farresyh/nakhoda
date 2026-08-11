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
import Badge from "@/components/ui/badge/Badge";
import AvatarText from "@/components/ui/avatar/AvatarText";
import StatCard from "@/components/common/StatCard";
import DataTableContainer from "@/components/common/DataTableContainer";
import { AlertIcon, CheckCircleIcon, TimeIcon } from "@/icons";
import {
  AnswerFeedbackCounts,
  AnswerFeedbackReviewStatus,
  AnswerFeedbackSummary,
  ApiError,
  listAnswerFeedback,
} from "@/lib/api";

type Tab = "all" | "pending" | "reviewed";

export default function AnswerFeedbackListManager() {
  const [reports, setReports] = useState<AnswerFeedbackSummary[]>([]);
  const [counts, setCounts] = useState<AnswerFeedbackCounts>({ total: 0, pending: 0, reviewed: 0 });
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [tab, setTab] = useState<Tab>("all");

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      const result = await listAnswerFeedback(tab === "all" ? undefined : (tab as AnswerFeedbackReviewStatus));
      setReports(result.answer_feedback.data);
      setCounts(result.counts);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load reported answers.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tab]);

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-4 md:grid-cols-3">
        <StatCard icon={<AlertIcon className="size-6" />} label="Total reports" value={counts.total} />
        <StatCard icon={<TimeIcon className="text-warning-500 size-6" />} label="Pending review" value={counts.pending} />
        <StatCard icon={<CheckCircleIcon className="text-success-500 size-6" />} label="Reviewed" value={counts.reviewed} />
      </div>

      <div className="rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-obsidian-outline-variant">
          <div>
            <h3 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Reported Answers</h3>
            <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
              Answers agents flagged as incorrect
            </p>
          </div>
          <div className="flex rounded-lg border border-gray-200 p-0.5 dark:border-obsidian-outline-variant">
            {(["all", "pending", "reviewed"] as Tab[]).map((value) => (
              <button
                key={value}
                onClick={() => setTab(value)}
                className={`rounded-md px-3 py-1.5 text-theme-sm font-medium capitalize transition ${
                  tab === value
                    ? "bg-brand-500 text-brand-950"
                    : "text-gray-500 hover:text-gray-800 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface"
                }`}
              >
                {value}
              </button>
            ))}
          </div>
        </div>

        {listError && (
          <div className="mx-5 mt-4 rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
            {listError}
          </div>
        )}

        {/* Desktop/tablet: table. */}
        <div className="hidden md:block">
          <DataTableContainer bordered={false}>
            <Table>
              <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
                <TableRow>
                  <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                    Agent
                  </TableCell>
                  <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                    Answer
                  </TableCell>
                  <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                    Reason
                  </TableCell>
                  <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                    Reported
                  </TableCell>
                  <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                    Status
                  </TableCell>
                </TableRow>
              </TableHeader>
              <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
                {isLoading && <TableSkeletonRows columns={5} />}
                {!isLoading && reports.length === 0 && (
                  <TableRow>
                    <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                      No reported answers right now.
                    </TableCell>
                  </TableRow>
                )}
                {reports.map((report) => (
                  <TableRow key={report.id}>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                      <div className="flex items-center gap-3">
                        <AvatarText name={report.agent?.name ?? "?"} className="h-8 w-8" />
                        <span className="text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">{report.agent?.name ?? "—"}</span>
                      </div>
                    </TableCell>
                    <TableCell className="px-5 py-4 text-start max-w-md">
                      <Link
                        href={`/leader/answer-feedback/${report.id}`}
                        className="block truncate font-medium text-gray-800 text-theme-sm hover:text-brand-800 dark:hover:text-brand-500 dark:text-obsidian-on-surface"
                      >
                        {report.message?.content ?? "(no content)"}
                      </Link>
                    </TableCell>
                    <TableCell className="px-5 py-4 text-start max-w-xs">
                      <span className="block truncate text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                        {report.reason ?? "—"}
                      </span>
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                      {new Date(report.created_at).toLocaleDateString()}
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                      <Badge size="sm" color={report.review_status === "reviewed" ? "success" : "warning"}>
                        {report.review_status === "reviewed" ? "Reviewed" : "Pending Review"}
                      </Badge>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </DataTableContainer>
        </div>

        {/* Mobile: stacked cards (default pattern, see MASTER.md §11). */}
        <div className="space-y-3 p-4 md:hidden">
          {isLoading &&
            Array.from({ length: 3 }).map((_, i) => (
              <div key={i} className="h-24 animate-pulse rounded-lg border border-gray-200 dark:border-obsidian-outline-variant" />
            ))}
          {!isLoading && reports.length === 0 && (
            <p className="rounded-lg border border-gray-200 px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant">
              No reported answers right now.
            </p>
          )}
          {reports.map((report) => (
            <Link
              key={report.id}
              href={`/leader/answer-feedback/${report.id}`}
              className="block rounded-lg border border-gray-200 p-4 dark:border-obsidian-outline-variant"
            >
              <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 items-center gap-2">
                  <AvatarText name={report.agent?.name ?? "?"} className="h-7 w-7 shrink-0" />
                  <span className="truncate text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{report.agent?.name ?? "—"}</span>
                </div>
                <Badge size="sm" color={report.review_status === "reviewed" ? "success" : "warning"}>
                  {report.review_status === "reviewed" ? "Reviewed" : "Pending Review"}
                </Badge>
              </div>
              <p className="mt-2 line-clamp-2 font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                {report.message?.content ?? "(no content)"}
              </p>
              {report.reason && (
                <p className="mt-1 line-clamp-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  Reason: {report.reason}
                </p>
              )}
              <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                Reported {new Date(report.created_at).toLocaleDateString()}
              </p>
            </Link>
          ))}
        </div>
      </div>
    </div>
  );
}

