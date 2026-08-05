import React from "react";

/**
 * KNOW-10: how an agent would receive this knowledge — not a real LLM call
 * (that's Phase 4), just a structural preview of the pieces the assistant
 * will draw from. approved_content is the grounding source, never shown to
 * agents verbatim/as a citation (PRD "internal source traceability").
 */
export default function AgentPreview({
  approvedContent,
  questionVariations,
  customerResponseExample,
}: {
  approvedContent: string;
  questionVariations?: string | null;
  customerResponseExample?: string | null;
}) {
  const questions = (questionVariations ?? "")
    .split("\n")
    .map((q) => q.trim())
    .filter(Boolean);

  return (
    <div className="space-y-4">
      {questions.length > 0 && (
        <div>
          <h5 className="mb-1.5 text-theme-xs font-medium text-gray-500 dark:text-gray-400">
            An agent might ask
          </h5>
          <ul className="list-disc space-y-1 pl-5 text-theme-sm text-gray-700 dark:text-gray-300">
            {questions.map((q, i) => (
              <li key={i}>{q}</li>
            ))}
          </ul>
        </div>
      )}
      {customerResponseExample && (
        <div>
          <h5 className="mb-1.5 text-theme-xs font-medium text-gray-500 dark:text-gray-400">
            Example customer-facing response
          </h5>
          <div className="rounded-lg bg-brand-50 px-4 py-3 text-theme-sm text-gray-800 dark:bg-brand-500/10 dark:text-white/90">
            {customerResponseExample}
          </div>
        </div>
      )}
      <div>
        <h5 className="mb-1.5 text-theme-xs font-medium text-gray-500 dark:text-gray-400">
          Full grounding content (internal — not shown to agents directly)
        </h5>
        <div className="whitespace-pre-wrap rounded-lg border border-gray-200 px-4 py-3 text-theme-sm text-gray-600 dark:border-gray-800 dark:text-gray-400">
          {approvedContent || "—"}
        </div>
      </div>
    </div>
  );
}
