"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import Badge from "@/components/ui/badge/Badge";
import { ApiError, OwnUnansweredQuestion, getOwnUnansweredQuestion } from "@/lib/api";

/**
 * UQ-12 (docs/prd.md §8.10, docs/adr.md ADR-024 #5/#8) — the agent-facing
 * read-only view a notification link or a `/chat/history` badge lands on.
 * Deliberately not injected as a chat message (ADR-024 #5) — this is a
 * standalone page, not part of `messages`/`useKnowledgeAssistantChat`.
 */
export default function ResolvedQuestionView({ questionId }: { questionId: number }) {
  const [question, setQuestion] = useState<OwnUnansweredQuestion | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    getOwnUnansweredQuestion(questionId)
      .then(setQuestion)
      .catch((err) => setError(err instanceof ApiError ? err.message : "Unable to load this question."));
  }, [questionId]);

  if (error) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {error}
      </div>
    );
  }

  if (!question) {
    return <div className="text-gray-500 text-theme-sm dark:text-gray-400">Loading...</div>;
  }

  const isPending = question.status === "pending_review" || question.status === "in_review";
  const answer =
    question.status === "published_as_knowledge"
      ? question.knowledge_item?.current_version?.approved_content
      : question.status === "resolved_without_knowledge"
        ? question.resolution_answer_text
        : null;

  return (
    <div className="mx-auto max-w-2xl space-y-4">
      <div className="rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-white/[0.03]">
        <p className="mb-2 text-theme-xs font-medium text-gray-500 dark:text-gray-400">Your question</p>
        <h2 className="mb-4 text-lg font-semibold text-gray-800 dark:text-white/90">{question.question_text}</h2>

        {isPending && (
          <p className="text-theme-sm text-gray-500 dark:text-gray-400">
            Your leader hasn&apos;t reviewed this yet — check back soon.
          </p>
        )}

        {question.status === "rejected" && (
          <p className="text-theme-sm text-gray-500 dark:text-gray-400">
            Your leader reviewed this and it won&apos;t be added as shared knowledge. Reach out to them directly if you
            still need an answer.
          </p>
        )}

        {answer && (
          <div className="rounded-lg bg-gray-50 p-4 dark:bg-white/[0.02]">
            <div className="mb-2 flex items-center gap-2">
              <Badge size="sm" color="success">
                {question.status === "published_as_knowledge" ? "Added to Knowledge Library" : "Answered by your leader"}
              </Badge>
            </div>
            <p className="whitespace-pre-wrap text-theme-sm text-gray-700 dark:text-gray-300">{answer}</p>
          </div>
        )}
      </div>

      <Link href="/chat/history" className="text-theme-sm text-brand-500 hover:underline">
        ← Back to conversation history
      </Link>
    </div>
  );
}
