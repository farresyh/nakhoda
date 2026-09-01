"use client";

import React, { useCallback, useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import AvatarText from "@/components/ui/avatar/AvatarText";
import Select from "@/components/form/Select";
import ResolveQuestionForm from "./ResolveQuestionForm";
import ConfirmDialog from "@/components/common/ConfirmDialog";
import { ChevronLeftIcon } from "@/icons";
import { ExternalLink, Globe } from "lucide-react";
import {
  ApiError,
  TeamLeader,
  UnansweredQuestionDetail,
  UnansweredQuestionStatus,
  assignUnansweredQuestion,
  getUnansweredQuestion,
  listLeaders,
  mergeUnansweredQuestionInto,
  rejectUnansweredQuestion,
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

const SCOPE_LABEL: Record<string, string> = {
  all: "All Knowledge",
  general: "General",
  product: "Specific Product",
};

// Written by UnansweredQuestionsListManager whenever its filtered/sorted
// list changes — read-only here, session-scoped rather than threaded
// through the URL (docs/prd.md §8.10 UQ-6's queue-review flow).
const QUEUE_STORAGE_KEY = "uq-queue";

export default function UnansweredQuestionDetailClient({ questionId }: { questionId: number }) {
  const router = useRouter();
  const [question, setQuestion] = useState<UnansweredQuestionDetail | null>(null);
  const [leaders, setLeaders] = useState<TeamLeader[]>([]);
  const [queue, setQueue] = useState<number[]>([]);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [isActing, setIsActing] = useState(false);
  const [confirmReject, setConfirmReject] = useState(false);

  const load = useCallback(() => {
    return getUnansweredQuestion(questionId)
      .then((data) => {
        setQuestion(data);
        setLoadError(null);
      })
      .catch((err) => setLoadError(err instanceof ApiError ? err.message : "Unable to load this question."));
  }, [questionId]);

  useEffect(() => {
    load();
    listLeaders().then(setLeaders).catch(() => setLeaders([]));
    try {
      const stored = sessionStorage.getItem(QUEUE_STORAGE_KEY);
      setQueue(stored ? JSON.parse(stored) : []);
    } catch {
      setQueue([]);
    }
  }, [load]);

  const isMerged = !!question?.merged_into_id;
  const isDecided = !!question && (isMerged || !["pending_review", "in_review"].includes(question.status));

  const queueIndex = queue.indexOf(questionId);
  const prevId = queueIndex > 0 ? queue[queueIndex - 1] : null;
  const nextId = queueIndex >= 0 && queueIndex < queue.length - 1 ? queue[queueIndex + 1] : null;

  async function handleAssign(value: string) {
    setActionError(null);
    setIsActing(true);
    try {
      await assignUnansweredQuestion(questionId, value ? Number(value) : null);
      await load();
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to assign this question.");
    } finally {
      setIsActing(false);
    }
  }

  async function handleMergeIntoBestMatch() {
    if (!question?.best_match) return;
    setActionError(null);
    setIsActing(true);
    try {
      await mergeUnansweredQuestionInto(questionId, question.best_match.id);
      await load();
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to merge into that question.");
    } finally {
      setIsActing(false);
    }
  }

  async function handleReject() {
    setConfirmReject(false);
    setActionError(null);
    setIsActing(true);
    try {
      await rejectUnansweredQuestion(questionId);
      await load();
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : "Unable to reject this question.");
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

  if (!question) {
    return <div className="text-gray-500 text-theme-sm dark:text-gray-400">Loading...</div>;
  }

  return (
    <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
      <div className="space-y-4 lg:col-span-2">
        <div className="rounded-xl border border-gray-200 bg-white dark:border-white/[0.05] dark:bg-white/[0.03]">
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-white/[0.05]">
            <div>
              <h3 className="text-base font-semibold text-gray-800 dark:text-white/90">{question.question_text}</h3>
              <p className="mt-1 text-theme-xs text-gray-500 dark:text-gray-400">
                {new Date(question.created_at).toLocaleString()}
              </p>
            </div>
            {queue.length > 0 && (
              <div className="flex items-center gap-2">
                {queueIndex >= 0 && (
                  <span className="text-theme-xs text-gray-500 dark:text-gray-400">
                    {queueIndex + 1} of {queue.length}
                  </span>
                )}
                <button
                  onClick={() => prevId && router.push(`/leader/unanswered-questions/${prevId}`)}
                  disabled={!prevId}
                  className="flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 text-gray-500 disabled:opacity-30 dark:border-gray-800 dark:text-gray-400"
                >
                  <ChevronLeftIcon />
                </button>
                <button
                  onClick={() => nextId && router.push(`/leader/unanswered-questions/${nextId}`)}
                  disabled={!nextId}
                  className="flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 text-gray-500 disabled:opacity-30 dark:border-gray-800 dark:text-gray-400"
                >
                  <ChevronLeftIcon className="rotate-180" />
                </button>
              </div>
            )}
          </div>

          {actionError && (
            <div className="mx-5 mt-4 rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {actionError}
            </div>
          )}

          {isMerged && question.merged_into && (
            <div className="mx-5 mt-4 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400">
              This question was merged into &ldquo;{question.merged_into.question_text}&rdquo; — review it there instead.
            </div>
          )}

          {!isDecided &&
            question.best_match &&
            !["rejected", "published_as_knowledge", "resolved_without_knowledge"].includes(question.best_match.status) && (
              <div className="mx-5 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warning-500/30 bg-warning-50 px-4 py-3 dark:border-warning-500/30 dark:bg-warning-500/15">
                <p className="text-sm text-warning-700 dark:text-warning-400">
                  This looks like a duplicate of &quot;{question.best_match.question_text}&quot;
                  {question.best_match_similarity ? ` (${Math.round(question.best_match_similarity * 100)}% similar)` : ""}.
                </p>
                <Button size="sm" variant="outline" onClick={handleMergeIntoBestMatch} disabled={isActing}>
                  Merge into it
                </Button>
              </div>
            )}

          {!isDecided && question.missing_context && (
            <div className="mx-5 mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 dark:border-amber-500/20 dark:bg-amber-500/10">
              <p className="text-theme-xs font-medium text-amber-700 dark:text-amber-400">Why the assistant couldn&apos;t answer</p>
              <p className="mt-1 text-sm text-amber-600 dark:text-amber-300">{question.missing_context}</p>
            </div>
          )}

          {/* docs/adr.md ADR-080 #4 — the agent self-recovered via a
              disambiguation pick; informational context only, doesn't
              change how this question is reviewed/resolved below. */}
          {question.agent_selected_chunk_label && (
            <div className="mx-5 mt-4 rounded-lg border border-brand-300/40 bg-brand-50 px-4 py-3 dark:border-brand-500/20 dark:bg-brand-500/10">
              <p className="text-theme-xs font-medium text-brand-800 dark:text-brand-400">Agent self-resolved via a suggested option</p>
              <p className="mt-1 text-sm text-brand-700 dark:text-brand-300">
                Picked: &quot;{question.agent_selected_chunk_label}&quot;
              </p>
            </div>
          )}

          {/* docs/adr.md ADR-087 #4 — Web Search Draft card for leader self-learning review */}
          {question.web_draft_answer && (
            <div className="mx-5 mt-4 rounded-xl border border-amber-300/60 bg-amber-50/70 p-4 dark:border-amber-500/20 dark:bg-amber-500/10">
              <div className="flex items-center gap-2 text-amber-900 dark:text-amber-300">
                <Globe className="h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" />
                <h4 className="text-theme-sm font-semibold">Draf Jawapan Carian Web (Self-Learning)</h4>
              </div>
              {question.web_search_query && (
                <p className="mt-1 text-theme-xs text-amber-800/80 dark:text-amber-400/80">
                  <span className="font-medium">Carian Query:</span> &ldquo;{question.web_search_query}&rdquo;
                </p>
              )}
              <div className="mt-2.5 rounded-lg border border-amber-200/60 bg-white/95 p-3 text-theme-sm text-gray-800 dark:border-amber-500/20 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface">
                <p className="whitespace-pre-wrap">{question.web_draft_answer}</p>
              </div>
              {question.web_search_sources && question.web_search_sources.length > 0 && (
                <div className="mt-2.5 flex flex-wrap items-center gap-1.5 text-theme-xs text-amber-900 dark:text-amber-300">
                  <span className="font-medium">Sumber:</span>
                  {question.web_search_sources.map((source, idx) => (
                    <a
                      key={idx}
                      href={source.url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1 rounded-md border border-amber-300/60 bg-white px-2 py-0.5 text-xs text-amber-900 hover:border-amber-500 dark:border-amber-500/30 dark:bg-obsidian-surface-container-high dark:text-amber-300"
                    >
                      <ExternalLink className="h-3 w-3" />
                      <span className="max-w-[150px] truncate">{source.title}</span>
                    </a>
                  ))}
                </div>
              )}
            </div>
          )}

          {question.merged_questions.length > 0 && (
            <div className="mx-5 mt-4 space-y-1 rounded-lg border border-gray-200 px-4 py-3 dark:border-gray-800">
              <p className="text-theme-xs font-medium text-gray-500 dark:text-gray-400">
                {question.merged_questions.length} similar question(s) merged into this one
              </p>
              {question.merged_questions.map((merged) => (
                <p key={merged.id} className="text-theme-sm text-gray-600 dark:text-gray-300">
                  &ldquo;{merged.question_text}&rdquo;
                </p>
              ))}
            </div>
          )}

          <div className="max-h-[420px] space-y-5 overflow-y-auto p-5">
            {!question.conversation && (
              <p className="text-theme-sm text-gray-500 dark:text-gray-400">
                The original conversation is no longer available.
              </p>
            )}
            {question.conversation?.messages.map((message) => (
              <div key={message.id} className="flex items-start gap-3">
                <AvatarText
                  name={message.role === "agent" ? question.agent?.name ?? "Agent" : "Nakhoda Assistant"}
                  className="h-9 w-9 shrink-0"
                />
                <div className="min-w-0 flex-1">
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-theme-sm font-medium text-gray-800 dark:text-white/90">
                      {message.role === "agent" ? question.agent?.name ?? "Agent" : "Nakhoda Assistant"}
                    </span>
                    <span className="text-theme-xs text-gray-400 dark:text-gray-500">
                      {new Date(message.created_at).toLocaleString()}
                    </span>
                  </div>
                  <p className="mt-1 whitespace-pre-wrap text-theme-sm text-gray-600 dark:text-gray-300">
                    {message.content}
                  </p>
                </div>
              </div>
            ))}
          </div>

          {!isDecided && <ResolveQuestionForm question={question} onResolved={load} />}
        </div>
      </div>

      <div className="space-y-4">
        <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
          <h3 className="mb-4 text-base font-semibold text-gray-800 dark:text-white/90">Question Details</h3>
          <dl className="space-y-3 text-theme-sm">
            <div className="flex items-center justify-between gap-2">
              <dt className="text-gray-500 dark:text-gray-400">Status</dt>
              <dd>
                <Badge size="sm" color={STATUS_BADGE[question.status]}>
                  {STATUS_LABEL[question.status]}
                </Badge>
              </dd>
            </div>
            <div className="flex items-center justify-between gap-2">
              <dt className="text-gray-500 dark:text-gray-400">Asked by</dt>
              <dd className="text-gray-800 dark:text-white/90">{question.agent?.name ?? "—"}</dd>
            </div>
            <div className="flex items-center justify-between gap-2">
              <dt className="text-gray-500 dark:text-gray-400">Asked</dt>
              <dd className="text-gray-800 dark:text-white/90">{new Date(question.created_at).toLocaleDateString()}</dd>
            </div>
            <div className="flex items-center justify-between gap-2">
              <dt className="text-gray-500 dark:text-gray-400">Scope</dt>
              <dd className="text-gray-800 dark:text-white/90">{SCOPE_LABEL[question.scope ?? "all"]}</dd>
            </div>
            {question.product && (
              <div className="flex items-center justify-between gap-2">
                <dt className="text-gray-500 dark:text-gray-400">Product</dt>
                <dd className="text-gray-800 dark:text-white/90">{question.product.name}</dd>
              </div>
            )}
            {question.category && (
              <div className="flex items-center justify-between gap-2">
                <dt className="text-gray-500 dark:text-gray-400">Category</dt>
                <dd className="text-gray-800 dark:text-white/90">{question.category.name}</dd>
              </div>
            )}
            {question.similar_question_count > 0 && (
              <div className="flex items-center justify-between gap-2">
                <dt className="text-gray-500 dark:text-gray-400">Frequency</dt>
                <dd className="text-gray-800 dark:text-white/90">{question.similar_question_count + 1} times</dd>
              </div>
            )}
          </dl>
        </div>

        {!isDecided && (
          <div className="space-y-3 rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
            <label className="block text-theme-xs font-medium text-gray-500 dark:text-gray-400">Assigned to</label>
            <Select
              options={leaders.map((leader) => ({ value: String(leader.id), label: leader.name }))}
              placeholder="Unassigned"
              defaultValue={question.assigned_to ? String(question.assigned_to.id) : ""}
              onChange={handleAssign}
            />
            <Button size="sm" variant="outline" className="w-full" onClick={() => setConfirmReject(true)} disabled={isActing}>
              Reject
            </Button>
          </div>
        )}
      </div>

      <ConfirmDialog
        isOpen={confirmReject}
        title="Reject question"
        message="Reject this question? The agent will not be notified."
        confirmLabel="Reject"
        isConfirming={isActing}
        onConfirm={handleReject}
        onCancel={() => setConfirmReject(false)}
      />
    </div>
  );
}
