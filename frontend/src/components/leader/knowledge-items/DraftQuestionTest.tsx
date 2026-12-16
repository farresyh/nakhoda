"use client";

import { useEffect, useRef, useState } from "react";
import type { DraftTestResult } from "@/lib/ai/draftPreview";
import Button from "@/components/ui/button/Button";

export type DraftTarget = { itemId: number; versionId: number; version: number; revision: string };

export default function DraftQuestionTest({ target }: { target: DraftTarget }) {
  const [question, setQuestion] = useState("");
  const [result, setResult] = useState<DraftTestResult | null>(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const active = useRef<AbortController | null>(null);
  useEffect(() => () => active.current?.abort(), []);

  async function test() {
    if (active.current || !question.trim()) return;
    const controller = new AbortController();
    active.current = controller;
    setBusy(true); setResult(null); setError("");
    try {
      const response = await fetch("/llm/knowledge-draft-preview", {
        method: "POST", cache: "no-store", signal: controller.signal,
        headers: { "Content-Type": "application/json", "X-Nakhoda-Preview": "1" },
        body: JSON.stringify({ itemId: target.itemId, versionId: target.versionId, revision: target.revision, question }),
      });
      if (response.redirected) throw new Error("Your session ended. Sign in and reopen the draft.");
      if (!response.headers.get("content-type")?.includes("application/json")) throw new Error("The preview is temporarily unavailable. Reload the editor and try again.");
      const data = await response.json();
      if (!response.ok) throw new Error(data.message ?? "Unable to test this draft.");
      if (!controller.signal.aborted) setResult(data);
    } catch (err) {
      if (!controller.signal.aborted) setError(err instanceof Error ? err.message : "Unable to test this draft.");
    } finally {
      if (active.current === controller) active.current = null;
      if (!controller.signal.aborted) setBusy(false);
    }
  }

  return <section aria-label="Test this saved draft" className="mb-5 space-y-3 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
    <h5 className="font-semibold">Test this saved draft · v{target.version}</h5>
    <p className="text-sm text-gray-600 dark:text-gray-400">Ask about Approved Content in this item only. This uses your team’s AI service, not web search, other items or instant scripts. Nothing is published or added to chat history.</p>
    <label className="block text-sm font-medium" htmlFor="draft-test-question">Your test question</label>
    <textarea id="draft-test-question" rows={2} maxLength={1000} value={question} disabled={busy}
      className="w-full rounded-lg border border-gray-300 bg-transparent p-3 text-sm dark:border-gray-600"
      onChange={e => { setQuestion(e.target.value); setResult(null); setError(""); }} />
    <Button size="sm" onClick={test} disabled={busy || !question.trim()}>{busy ? "Testing…" : "Test question"}</Button>
    {error && <p role="alert" className="text-sm text-error-600">{error}</p>}
    {result && <div role="status" className="space-y-2 text-sm">
      <h6 className="font-semibold">{result.status === "answered" ? "Preview answer" : result.status === "insufficient" ? "Not supported by this draft" : result.status === "clarify" ? "Needs clarification" : "Assistant response"}</h6>
      <p className="whitespace-pre-wrap break-words">{result.answer}</p>
      {result.sources.length > 0 ? <details><summary className="cursor-pointer font-medium">Source: {result.title} · saved draft v{result.version} · Approved Content</summary>
        {result.sources.map(s => <blockquote key={s.index} className="mt-2 whitespace-pre-wrap break-words border-l-2 pl-3">{s.content}</blockquote>)}
      </details> : <p>No source was cited.</p>}
    </div>}
  </section>;
}
