"use client";

import React, { useState } from "react";
import Link from "next/link";
import Badge from "@/components/ui/badge/Badge";
import AvatarText from "@/components/ui/avatar/AvatarText";
import Input from "@/components/form/input/InputField";
import StatCard from "@/components/common/StatCard";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import { AlertIcon, CheckCircleIcon, TimeIcon } from "@/icons";
import {
  ApiError,
  UnansweredQuestionCounts,
  UnansweredQuestionStatus,
  UnansweredQuestionSummary,
  listUnansweredQuestions,
} from "@/lib/api";
import useStaleWhileRefetch from "@/hooks/useStaleWhileRefetch";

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

const INITIAL_DATA = { questions: [] as UnansweredQuestionSummary[], counts: { total: 0, pending: 0, resolved: 0 } as UnansweredQuestionCounts };

export default function UnansweredQuestionsListManager() {
  const [search, setSearch] = useState("");
  const [tab, setTab] = useState<Tab>("all");

  const {
    data: { questions, counts },
    isLoading,
    isRefetching,
    error: listError,
  } = useStaleWhileRefetch(
    async () => {
      const result = await listUnansweredQuestions({
        search: search || undefined,
        group: tab === "all" ? undefined : tab,
      });
      sessionStorage.setItem(QUEUE_STORAGE_KEY, JSON.stringify(result.questions.data.map((q) => q.id)));
      return { questions: result.questions.data, counts: result.counts };
    },
    [search, tab],
    INITIAL_DATA,
    (err) => (err instanceof ApiError ? err.message : "Unable to load unanswered questions.")
  );

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-4 md:grid-cols-3">
        <StatCard icon={<AlertIcon className="size-6" />} label="Total questions" value={counts.total} />
        <StatCard icon={<TimeIcon className="text-warning-500 size-6" />} label="Pending review" value={counts.pending} />
        <StatCard icon={<CheckCircleIcon className="text-success-500 size-6" />} label="Resolved" value={counts.resolved} />
      </div>

      <div className="rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-obsidian-outline-variant">
          <div>
            <h3 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Unanswered Questions</h3>
            <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Your most recent unanswered questions</p>
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <div className="flex rounded-lg border border-gray-200 p-0.5 dark:border-obsidian-outline-variant">
              {(["all", "pending", "resolved"] as Tab[]).map((value) => (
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

        {/* Desktop/tablet: table. ADR-067: lg:1024px split-point, not md:768px. */}
        <div className="hidden lg:block">
          <DataTableContainer bordered={false}>
            {isLoading ? (
              <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
                {Array.from({ length: 4 }).map((_, i) => (
                  <div key={i} className="flex gap-5 px-5 py-4">
                    {Array.from({ length: 6 }).map((__, j) => (
                      <div
                        key={j}
                        className="h-4 animate-pulse flex-1 rounded bg-gray-200 dark:bg-white/[0.06]"
                        style={{ flexBasis: j === 0 ? "40%" : "10%" }}
                      />
                    ))}
                  </div>
                ))}
              </div>
            ) : (
              <DataTable
                value={questions}
                className={isRefetching ? "opacity-60" : ""}
                paginator
                rows={10}
                rowsPerPageOptions={[10, 25, 50]}
                emptyMessage={
                  <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No unanswered questions right now.
                  </div>
                }
              >
                <Column
                  field="agent.name"
                  header="Asked by"
                  sortable
                  headerClassName={STICKY_FIRST_COL_CLASS}
                  bodyClassName={STICKY_FIRST_COL_CLASS}
                  body={(question: UnansweredQuestionSummary) => (
                    <div className="flex items-center gap-3">
                      <AvatarText name={question.agent?.name ?? "?"} className="h-8 w-8" />
                      <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">{question.agent?.name ?? "—"}</span>
                    </div>
                  )}
                />
                <Column
                  field="question_text"
                  header="Question"
                  sortable
                  body={(question: UnansweredQuestionSummary) => (
                    <Link
                      href={`/leader/unanswered-questions/${question.id}`}
                      className="block max-w-md font-medium text-gray-800 text-theme-sm hover:text-brand-800 dark:hover:text-brand-500 dark:text-obsidian-on-surface"
                    >
                      {question.question_text}
                    </Link>
                  )}
                />
                <Column
                  field="similar_question_count"
                  header="Similar"
                  sortable
                  body={(question: UnansweredQuestionSummary) => (
                    <span className="whitespace-nowrap text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                      {question.similar_question_count > 0 ? `+${question.similar_question_count}` : "—"}
                    </span>
                  )}
                />
                <Column
                  field="assigned_to.name"
                  header="Assigned to"
                  sortable
                  body={(question: UnansweredQuestionSummary) => (
                    <span className="whitespace-nowrap text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                      {question.assigned_to?.name ?? "Unassigned"}
                    </span>
                  )}
                />
                <Column
                  field="created_at"
                  header="Asked"
                  sortable
                  body={(question: UnansweredQuestionSummary) => (
                    <span className="whitespace-nowrap text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                      {new Date(question.created_at).toLocaleDateString()}
                    </span>
                  )}
                />
                <Column
                  field="status"
                  header="Status"
                  sortable
                  headerClassName={STICKY_LAST_COL_CLASS}
                  bodyClassName={STICKY_LAST_COL_CLASS}
                  body={(question: UnansweredQuestionSummary) => (
                    <Badge size="sm" color={STATUS_BADGE[question.status]}>
                      {STATUS_LABEL[question.status]}
                    </Badge>
                  )}
                />
              </DataTable>
            )}
          </DataTableContainer>
        </div>

        {/* Card view below lg:1024px (ADR-067), default pattern from here on, see MASTER.md §11. */}
        <div className={`space-y-3 p-4 lg:hidden ${isRefetching ? "opacity-60" : ""}`}>
          {isLoading &&
            Array.from({ length: 3 }).map((_, i) => (
              <div key={i} className="h-24 animate-pulse rounded-lg border border-gray-200 dark:border-obsidian-outline-variant" />
            ))}
          {!isLoading && questions.length === 0 && (
            <p className="rounded-lg border border-gray-200 px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant">
              No unanswered questions right now.
            </p>
          )}
          {questions.map((question) => (
            <Link
              key={question.id}
              href={`/leader/unanswered-questions/${question.id}`}
              className="block rounded-lg border border-gray-200 p-4 dark:border-obsidian-outline-variant"
            >
              <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 items-center gap-2">
                  <AvatarText name={question.agent?.name ?? "?"} className="h-7 w-7 shrink-0" />
                  <span className="truncate text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{question.agent?.name ?? "—"}</span>
                </div>
                <Badge size="sm" color={STATUS_BADGE[question.status]}>
                  {STATUS_LABEL[question.status]}
                </Badge>
              </div>
              <p className="mt-2 line-clamp-2 font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                {question.question_text}
              </p>
              <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                {question.assigned_to?.name ?? "Unassigned"} · Asked {new Date(question.created_at).toLocaleDateString()}
                {question.similar_question_count > 0 && ` · +${question.similar_question_count} similar`}
              </p>
            </Link>
          ))}
        </div>
      </div>
    </div>
  );
}

