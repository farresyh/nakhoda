"use client";

import React, { useState } from "react";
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
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { AlertIcon, CheckCircleIcon, TimeIcon } from "@/icons";
import {
  AnswerFeedbackCounts,
  AnswerFeedbackReviewStatus,
  AnswerFeedbackSummary,
  ApiError,
  listAnswerFeedback,
} from "@/lib/api";
import useStaleWhileRefetch from "@/hooks/useStaleWhileRefetch";

type Tab = "all" | "pending" | "reviewed";

const INITIAL_DATA = { reports: [] as AnswerFeedbackSummary[], counts: { total: 0, pending: 0, reviewed: 0 } as AnswerFeedbackCounts };

export default function AnswerFeedbackListManager() {
  const [tab, setTab] = useState<Tab>("all");

  const {
    data: { reports, counts },
    isLoading,
    isRefetching,
    error: listError,
  } = useStaleWhileRefetch(
    async () => {
      const result = await listAnswerFeedback(tab === "all" ? undefined : (tab as AnswerFeedbackReviewStatus));
      return { reports: result.answer_feedback.data, counts: result.counts };
    },
    [tab],
    INITIAL_DATA,
    (err) => (err instanceof ApiError ? err.message : "Unable to load reported answers.")
  );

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

        {/* Desktop/tablet: table. ADR-067: lg:1024px split-point, not md:768px. */}
        <div className="hidden lg:block">
          <DataTableContainer bordered={false}>
            <Table>
              <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
                <TableRow>
                  <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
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
                  <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                    Status
                  </TableCell>
                </TableRow>
              </TableHeader>
              <TableBody className={`divide-y divide-gray-100 dark:divide-obsidian-outline-variant ${isRefetching ? "opacity-60" : ""}`}>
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
                    <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_FIRST_COL_CLASS}`}>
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
                    <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_LAST_COL_CLASS}`}>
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

        {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
        <div className={`space-y-3 p-4 lg:hidden ${isRefetching ? "opacity-60" : ""}`}>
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

