"use client";

import React, { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import AvatarText from "@/components/ui/avatar/AvatarText";
import {
  AnswerFeedbackDetail,
  ApiError,
  getAnswerFeedback,
  markAnswerFeedbackReviewed,
} from "@/lib/api";

export default function AnswerFeedbackDetailClient({ feedbackId }: { feedbackId: number }) {
  const [report, setReport] = useState<AnswerFeedbackDetail | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [isActing, setIsActing] = useState(false);
  const [internalNote, setInternalNote] = useState("");

  const load = useCallback(() => {
    return getAnswerFeedback(feedbackId)
      .then((data) => {
        setReport(data);
        setLoadError(null);
      })
      .catch((err) => setLoadError(err instanceof ApiError ? err.message : "Unable to load this report."));
  }, [feedbackId]);

  useEffect(() => {
    load();
  }, [load]);

  async function handleMarkReviewed() {
    setActionError(null);
    setIsActing(true);
    try {
      await markAnswerFeedbackReviewed(feedbackId, internalNote);
      await load();
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to mark this report reviewed.");
    } finally {
      setIsActing(false);
    }
  }

  if (loadError) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {loadError}
      </div>
    );
  }

  if (!report) {
    return <div className="text-gray-500 text-theme-sm dark:text-gray-400">Loading...</div>;
  }

  const isReviewed = report.review_status === "reviewed";

  return (
    <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
      <div className="space-y-4 lg:col-span-2">
        <div className="rounded-xl border border-gray-200 bg-white dark:border-white/[0.05] dark:bg-white/[0.03]">
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-white/[0.05]">
            <div>
              <h3 className="text-base font-semibold text-gray-800 dark:text-white/90">Reported Answer</h3>
              <p className="mt-1 text-theme-xs text-gray-500 dark:text-gray-400">
                {new Date(report.created_at).toLocaleString()}
              </p>
            </div>
            <Badge size="sm" color={isReviewed ? "success" : "warning"}>
              {isReviewed ? "Reviewed" : "Pending Review"}
            </Badge>
          </div>

          {actionError && (
            <div className="mx-5 mt-4 rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {actionError}
            </div>
          )}

          {report.reason && (
            <div className="mx-5 mt-4 rounded-lg border border-warning-500/30 bg-warning-50 px-4 py-3 dark:border-warning-500/30 dark:bg-warning-500/15">
              <p className="text-theme-xs font-medium text-warning-700 dark:text-warning-400">Agent&apos;s reason</p>
              <p className="mt-1 text-theme-sm text-warning-700 dark:text-warning-300">{report.reason}</p>
            </div>
          )}

          {/* ADR-028 #5 — the full conversation thread, not just the isolated
              flagged message, so the leader can see how the question arose. */}
          <div className="max-h-[420px] space-y-5 overflow-y-auto p-5">
            {report.message.conversation.messages.map((message) => (
              <div
                key={message.id}
                className={`flex items-start gap-3 rounded-lg ${
                  message.id === report.message.id ? "bg-warning-50 p-2 dark:bg-warning-500/10" : ""
                }`}
              >
                <AvatarText name={message.role === "agent" ? report.agent?.name ?? "Agent" : "Nakhoda Assistant"} className="h-9 w-9 shrink-0" />
                <div className="min-w-0 flex-1">
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-theme-sm font-medium text-gray-800 dark:text-white/90">
                      {message.role === "agent" ? report.agent?.name ?? "Agent" : "Nakhoda Assistant"}
                    </span>
                    <span className="text-theme-xs text-gray-400 dark:text-gray-500">
                      {new Date(message.created_at).toLocaleString()}
                    </span>
                  </div>
                  <p className="mt-1 whitespace-pre-wrap text-theme-sm text-gray-600 dark:text-gray-300">
                    {message.content ?? "—"}
                  </p>
                </div>
              </div>
            ))}
          </div>

          {!isReviewed && (
            <div className="space-y-3 border-t border-gray-100 px-5 py-4 dark:border-white/[0.05]">
              <div>
                <label htmlFor="internal-note" className="mb-1.5 block text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                  Internal note (optional — never shown to the agent)
                </label>
                <textarea
                  id="internal-note"
                  rows={2}
                  value={internalNote}
                  onChange={(e) => setInternalNote(e.target.value)}
                  maxLength={2000}
                  placeholder="e.g. Knowledge item #42 needs updating — confirmed with product team."
                  className="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 text-theme-sm text-gray-800 outline-none placeholder:text-gray-400 focus:border-brand-300 dark:border-gray-700 dark:text-white/90 dark:placeholder:text-gray-500"
                />
              </div>
              <div className="flex justify-end">
                <Button size="sm" onClick={handleMarkReviewed} disabled={isActing}>
                  {isActing ? "Marking..." : "Mark Reviewed"}
                </Button>
              </div>
            </div>
          )}
        </div>
      </div>

      <div className="space-y-4">
        <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
          <h3 className="mb-4 text-base font-semibold text-gray-800 dark:text-white/90">Report Details</h3>
          <dl className="space-y-3 text-theme-sm">
            <div className="flex items-center justify-between gap-2">
              <dt className="text-gray-500 dark:text-gray-400">Reported by</dt>
              <dd className="text-gray-800 dark:text-white/90">{report.agent?.name ?? "—"}</dd>
            </div>
            <div className="flex items-center justify-between gap-2">
              <dt className="text-gray-500 dark:text-gray-400">Reported</dt>
              <dd className="text-gray-800 dark:text-white/90">{new Date(report.created_at).toLocaleDateString()}</dd>
            </div>
            {isReviewed && (
              <>
                <div className="flex items-center justify-between gap-2">
                  <dt className="text-gray-500 dark:text-gray-400">Reviewed by</dt>
                  <dd className="text-gray-800 dark:text-white/90">{report.reviewed_by?.name ?? "—"}</dd>
                </div>
                <div className="flex items-center justify-between gap-2">
                  <dt className="text-gray-500 dark:text-gray-400">Reviewed</dt>
                  <dd className="text-gray-800 dark:text-white/90">
                    {report.reviewed_at ? new Date(report.reviewed_at).toLocaleDateString() : "—"}
                  </dd>
                </div>
              </>
            )}
          </dl>
          {isReviewed && report.internal_note && (
            <div className="mt-4 rounded-lg border border-gray-100 bg-gray-50 px-3 py-2.5 dark:border-white/[0.05] dark:bg-white/[0.03]">
              <p className="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Internal note</p>
              <p className="mt-1 whitespace-pre-wrap text-theme-sm text-gray-700 dark:text-gray-300">{report.internal_note}</p>
            </div>
          )}
        </div>

        {/* ADR-028 #6 — cited knowledge, or a graceful empty-state when the
            outcome (blocked/canned/insufficient) never cited anything. */}
        <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
          <h3 className="mb-4 text-base font-semibold text-gray-800 dark:text-white/90">Cited Knowledge</h3>
          {report.message.sources.length === 0 ? (
            <p className="text-theme-sm text-gray-500 dark:text-gray-400">
              This wasn&apos;t a real AI-generated answer citing knowledge — nothing was retrieved for it.
            </p>
          ) : (
            <ul className="space-y-2">
              {report.message.sources.map((source) => (
                <li key={source.id}>
                  {source.knowledge_version?.knowledge_item ? (
                    <Link
                      href={`/leader/knowledge-items/${source.knowledge_version.knowledge_item.id}/edit`}
                      className="block rounded-lg border border-gray-100 px-3 py-2 text-theme-sm font-medium text-brand-800 dark:text-brand-500 hover:underline dark:border-white/[0.05]"
                    >
                      {source.knowledge_version.knowledge_item.title}
                    </Link>
                  ) : (
                    <span className="block rounded-lg border border-gray-100 px-3 py-2 text-theme-sm text-gray-500 dark:border-white/[0.05] dark:text-gray-400">
                      Source knowledge item no longer available
                    </span>
                  )}
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
    </div>
  );
}
