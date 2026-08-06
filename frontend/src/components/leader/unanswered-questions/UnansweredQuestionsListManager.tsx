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
import Input from "@/components/form/input/InputField";
import { AlertIcon, CheckCircleIcon, TimeIcon } from "@/icons";
import {
  ApiError,
  UnansweredQuestionCounts,
  UnansweredQuestionStatus,
  UnansweredQuestionSummary,
  listUnansweredQuestions,
} from "@/lib/api";

const STATUS_BADGE: Record<UnansweredQuestionStatus, "light" | "success" | "warning" | "info" | "error" | "primary"> = {
  pending_review: "warning",
  in_review: "info",
  draft_prepared: "primary",
  published_as_knowledge: "success",
  resolved_without_knowledge: "success",
  rejected: "error",
};

const STATUS_LABEL: Record<UnansweredQuestionStatus, string> = {
  pending_review: "Pending Review",
  in_review: "In Review",
  draft_prepared: "Draft Prepared",
  published_as_knowledge: "Published as Knowledge",
  resolved_without_knowledge: "Resolved Without Knowledge",
  rejected: "Rejected",
};

// The order the detail page's prev/next navigation reads back
// (docs/prd.md §8.10 UQ-6) — session-scoped, not threaded through the URL,
// so it always reflects whatever the leader was just looking at.
const QUEUE_STORAGE_KEY = "uq-queue";

type Tab = "all" | "pending" | "resolved";

export default function UnansweredQuestionsListManager() {
  const [questions, setQuestions] = useState<UnansweredQuestionSummary[]>([]);
  const [counts, setCounts] = useState<UnansweredQuestionCounts>({ total: 0, pending: 0, resolved: 0 });
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [search, setSearch] = useState("");
  const [tab, setTab] = useState<Tab>("all");

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      const result = await listUnansweredQuestions({
        search: search || undefined,
        group: tab === "all" ? undefined : tab,
      });
      setQuestions(result.questions.data);
      setCounts(result.counts);
      sessionStorage.setItem(QUEUE_STORAGE_KEY, JSON.stringify(result.questions.data.map((q) => q.id)));
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load unanswered questions.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    const timeout = setTimeout(refresh, 250);
    return () => clearTimeout(timeout);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search, tab]);

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <StatCard icon={<AlertIcon className="text-gray-800 size-6 dark:text-white/90" />} label="Total questions" value={counts.total} />
        <StatCard icon={<TimeIcon className="text-warning-500 size-6" />} label="Pending review" value={counts.pending} />
        <StatCard icon={<CheckCircleIcon className="text-success-500 size-6" />} label="Resolved" value={counts.resolved} />
      </div>

      <div className="rounded-2xl border border-gray-200 bg-white dark:border-white/[0.05] dark:bg-white/[0.03]">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-white/[0.05]">
          <div>
            <h3 className="text-lg font-semibold text-gray-800 dark:text-white/90">Unanswered Questions</h3>
            <p className="text-theme-sm text-gray-500 dark:text-gray-400">Your most recent unanswered questions</p>
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <div className="flex rounded-lg border border-gray-200 p-0.5 dark:border-gray-800">
              {(["all", "pending", "resolved"] as Tab[]).map((value) => (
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
            <div className="w-full max-w-xs">
              <Input placeholder="Search questions..." value={search} onChange={(e) => setSearch(e.target.value)} />
            </div>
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
                  Asked by
                </TableCell>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Question
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Similar
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Assigned to
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Asked
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Status
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-white/[0.05]">
              {isLoading && <TableSkeletonRows columns={6} />}
              {!isLoading && questions.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">
                    No unanswered questions right now.
                  </TableCell>
                </TableRow>
              )}
              {questions.map((question) => (
                <TableRow key={question.id}>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <div className="flex items-center gap-3">
                      <AvatarText name={question.agent?.name ?? "?"} className="h-8 w-8" />
                      <span className="text-theme-sm text-gray-700 dark:text-gray-300">{question.agent?.name ?? "—"}</span>
                    </div>
                  </TableCell>
                  <TableCell className="px-5 py-4 text-start max-w-md">
                    <Link
                      href={`/leader/unanswered-questions/${question.id}`}
                      className="block font-medium text-gray-800 text-theme-sm hover:text-brand-500 dark:text-white/90"
                    >
                      {question.question_text}
                    </Link>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-gray-400">
                    {question.similar_question_count > 0 ? `+${question.similar_question_count}` : "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-gray-400">
                    {question.assigned_to?.name ?? "Unassigned"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-gray-400">
                    {new Date(question.created_at).toLocaleDateString()}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={STATUS_BADGE[question.status]}>
                      {STATUS_LABEL[question.status]}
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
