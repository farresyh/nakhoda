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
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <StatCard icon={<AlertIcon className="text-gray-800 size-6 dark:text-white/90" />} label="Total reports" value={counts.total} />
        <StatCard icon={<TimeIcon className="text-warning-500 size-6" />} label="Pending review" value={counts.pending} />
        <StatCard icon={<CheckCircleIcon className="text-success-500 size-6" />} label="Reviewed" value={counts.reviewed} />
      </div>

      <div className="rounded-2xl border border-gray-200 bg-white dark:border-white/[0.05] dark:bg-white/[0.03]">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-white/[0.05]">
          <div>
            <h3 className="text-lg font-semibold text-gray-800 dark:text-white/90">Reported Answers</h3>
            <p className="text-theme-sm text-gray-500 dark:text-gray-400">
              Answers agents flagged as incorrect
            </p>
          </div>
          <div className="flex rounded-lg border border-gray-200 p-0.5 dark:border-gray-800">
            {(["all", "pending", "reviewed"] as Tab[]).map((value) => (
              <button
                key={value}
                onClick={() => setTab(value)}
                className={`rounded-md px-3 py-1.5 text-theme-sm font-medium capitalize transition ${
                  tab === value
                    ? "bg-brand-500 text-white"
                    : "text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white"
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

        <div className="max-w-full overflow-x-auto">
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-white/[0.05]">
              <TableRow>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Agent
                </TableCell>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Answer
                </TableCell>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Reason
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Reported
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Status
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-white/[0.05]">
              {isLoading && <TableSkeletonRows columns={5} />}
              {!isLoading && reports.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">
                    No reported answers right now.
                  </TableCell>
                </TableRow>
              )}
              {reports.map((report) => (
                <TableRow key={report.id}>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <div className="flex items-center gap-3">
                      <AvatarText name={report.agent?.name ?? "?"} className="h-8 w-8" />
                      <span className="text-theme-sm text-gray-700 dark:text-gray-300">{report.agent?.name ?? "—"}</span>
                    </div>
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start max-w-md">
                    <Link
                      href={`/leader/answer-feedback/${report.id}`}
                      className="block truncate font-medium text-gray-800 text-theme-sm hover:text-brand-500 dark:text-white/90"
                    >
                      {report.message?.content ?? "(no content)"}
                    </Link>
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start max-w-xs">
                    <span className="block truncate text-theme-sm text-gray-500 dark:text-gray-400">
                      {report.reason ?? "—"}
                    </span>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-gray-400">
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
        </div>
      </div>
    </div>
  );
}

function StatCard({ icon, label, value }: { icon: React.ReactNode; label: string; value: number }) {
  return (
    <div className="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03] md:p-6">
      <div className="flex items-center justify-center w-12 h-12 bg-gray-100 rounded-xl dark:bg-gray-800">{icon}</div>
      <div className="mt-5">
        <span className="text-sm text-gray-500 dark:text-gray-400">{label}</span>
        <h4 className="mt-2 font-bold text-gray-800 text-title-sm dark:text-white/90">{value.toLocaleString()}</h4>
      </div>
    </div>
  );
}
