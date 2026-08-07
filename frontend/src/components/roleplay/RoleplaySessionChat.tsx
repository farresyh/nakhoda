"use client";

import React, { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import Button from "@/components/ui/button/Button";
import Badge from "@/components/ui/badge/Badge";
import { Drama, Lightbulb, List, PhoneOff, RotateCcw, Zap } from "lucide-react";
import { PaperPlaneIcon } from "@/icons/index";
import {
  ApiError,
  RoleplayMessage,
  RoleplaySession,
  endRoleplaySession,
  generateRoleplayCoaching,
  generateRoleplayOpening,
  getRoleplaySession,
  restartRoleplaySession,
  sendRoleplayTurn,
} from "@/lib/api";

function TypingIndicator() {
  return (
    <span className="inline-flex items-center gap-1 px-1 py-2">
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400 [animation-delay:-0.3s]" />
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400 [animation-delay:-0.15s]" />
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400" />
    </span>
  );
}

/**
 * ROLE-1..11 (docs/prd.md §8.5), docs/adr.md ADR-026. Start, turn-by-turn
 * chat, End+coaching report, and Restart all live on this one screen; Repeat
 * (ROLE-11) is the history page's job (RoleplayHistoryManager), reusing
 * createRoleplaySession the same way this screen's "Start" button does.
 * Non-streaming (sendRoleplayTurn resolves with the full customer reply at
 * once, ADR-026 #5's synchronous-flow reasoning applied to turns too) — a
 * typing indicator covers the wait instead of a token-by-token stream.
 *
 * The customer speaks first (2026-08-07): a freshly-started session with no
 * messages yet auto-triggers generateRoleplayOpening() once, so the agent
 * always has something concrete to react to rather than an empty box.
 */
export default function RoleplaySessionChat({ sessionId }: { sessionId: number }) {
  const router = useRouter();
  const [session, setSession] = useState<RoleplaySession | null>(null);
  const [messages, setMessages] = useState<RoleplayMessage[]>([]);
  const [input, setInput] = useState("");
  const [isLoading, setIsLoading] = useState(true);
  const [isSending, setIsSending] = useState(false);
  const [isEnding, setIsEnding] = useState(false);
  const [isRestarting, setIsRestarting] = useState(false);
  const [isGeneratingReport, setIsGeneratingReport] = useState(false);
  const [reportError, setReportError] = useState<string | null>(null);
  const [isOpeningTurn, setIsOpeningTurn] = useState(false);
  const [openingError, setOpeningError] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const scrollRef = useRef<HTMLDivElement>(null);
  const openingRequestedRef = useRef(false);

  useEffect(() => {
    let cancelled = false;
    setIsLoading(true);
    openingRequestedRef.current = false;
    getRoleplaySession(sessionId)
      .then((s) => {
        if (cancelled) return;
        setSession(s);
        setMessages(s.messages ?? []);
      })
      .catch((err) => !cancelled && setError(err instanceof ApiError ? err.message : "Unable to load this session."))
      .finally(() => !cancelled && setIsLoading(false));
    return () => {
      cancelled = true;
    };
  }, [sessionId]);

  async function requestOpening() {
    setOpeningError(null);
    setIsOpeningTurn(true);
    try {
      const customerMessage = await generateRoleplayOpening(sessionId);
      setMessages((prev) => (prev.length === 0 ? [customerMessage] : prev));
    } catch (err) {
      setOpeningError(err instanceof ApiError ? err.message : "The customer couldn't start the conversation right now.");
    } finally {
      setIsOpeningTurn(false);
    }
  }

  useEffect(() => {
    if (isLoading || !session || session.status !== "active" || messages.length > 0) return;
    if (openingRequestedRef.current) return;
    openingRequestedRef.current = true;
    requestOpening();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isLoading, session, messages.length]);

  useEffect(() => {
    scrollRef.current?.scrollTo({ top: scrollRef.current.scrollHeight, behavior: "smooth" });
  }, [messages, isSending, isOpeningTurn]);

  async function handleSend() {
    const text = input.trim();
    if (!text || isSending) return;

    setInput("");
    setError(null);
    setIsSending(true);
    // Optimistic — the real persisted row (with a real id) replaces this
    // once the turn resolves; a temporary negative id avoids key collisions.
    const optimisticAgentMessage: RoleplayMessage = {
      id: -Date.now(),
      roleplay_session_id: sessionId,
      role: "agent",
      content: text,
      created_at: new Date().toISOString(),
    };
    setMessages((prev) => [...prev, optimisticAgentMessage]);

    try {
      const { agent_message, customer_message, session_ended } = await sendRoleplayTurn(sessionId, text);
      setMessages((prev) => [...prev.filter((m) => m.id !== optimisticAgentMessage.id), agent_message, customer_message]);
      // ADR-033 #5 — Quick Drill auto-ends after round 5's customer reply;
      // the backend already flipped status, so just pull the fresh session
      // (picks up status/ended_at) and reuse the same coaching-report flow
      // the explicit End button triggers, no separate wrap-up path.
      if (session_ended) {
        const refreshed = await getRoleplaySession(sessionId);
        setSession(refreshed);
        await generateReport();
      }
    } catch (err) {
      setMessages((prev) => prev.filter((m) => m.id !== optimisticAgentMessage.id));
      setError(err instanceof ApiError ? err.message : "The customer couldn't respond right now. Please try again.");
      setInput(text);
    } finally {
      setIsSending(false);
    }
  }

  async function generateReport() {
    setReportError(null);
    setIsGeneratingReport(true);
    try {
      const withReport = await generateRoleplayCoaching(sessionId);
      setSession(withReport);
    } catch (err) {
      setReportError(err instanceof ApiError ? err.message : "Could not generate the coaching report. You can try again.");
    } finally {
      setIsGeneratingReport(false);
    }
  }

  async function handleEnd() {
    if (isEnding || isSending) return;
    setIsEnding(true);
    setError(null);
    try {
      const ended = await endRoleplaySession(sessionId);
      setSession(ended);
      await generateReport();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Could not end this session. Please try again.");
    } finally {
      setIsEnding(false);
    }
  }

  async function handleRestart() {
    if (isRestarting || isSending) return;
    setIsRestarting(true);
    setError(null);
    try {
      const newSession = await restartRoleplaySession(sessionId);
      router.push(`/roleplay/${newSession.id}`);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Could not restart this session. Please try again.");
      setIsRestarting(false);
    }
  }

  if (isLoading) {
    return (
      <div className="flex h-[calc(100vh-180px)] items-center justify-center rounded-2xl border border-gray-200 bg-white text-sm text-gray-400 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-500">
        Loading session…
      </div>
    );
  }

  if (!session) {
    return (
      <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
        {error ?? "Session not found."}
      </div>
    );
  }

  const isEnded = session.status !== "active";
  const hasReport = session.coaching_score !== null;
  // ADR-033 #3/#6 — 5-round cap is backend-enforced (derived COUNT()); this
  // is purely a display re-derivation of the same count for the "Round X of
  // 5" indicator, quick_drill only.
  const isQuickDrill = session.mode === "quick_drill";
  const agentRoundsSoFar = messages.filter((m) => m.role === "agent").length;

  return (
    <div className="space-y-6">
    <div className="flex h-[calc(100vh-320px)] flex-col rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
      <div className="flex flex-col gap-2 border-b border-gray-200 px-5 py-4 dark:border-gray-800 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div className="flex items-center gap-2">
            <Drama className="h-5 w-5 shrink-0 text-brand-500" />
            <h2 className="text-lg font-semibold text-gray-800 dark:text-white/90">{session.scenario_title}</h2>
          </div>
          <div className="mt-2 flex flex-wrap items-center gap-2">
            {isQuickDrill && (
              <Badge size="sm" color="warning">
                <Zap className="mr-1 inline h-3 w-3" />
                Quick Drill{!isEnded ? ` — Round ${Math.min(agentRoundsSoFar + 1, 5)} of 5` : ""}
              </Badge>
            )}
            <Badge size="sm" color="primary">{session.training_type_name}</Badge>
            <Badge size="sm" color="light">{session.customer_personality}</Badge>
            <Badge size="sm" color="light">{session.difficulty.charAt(0).toUpperCase() + session.difficulty.slice(1)}</Badge>
            {isEnded && (
              <Badge size="sm" color={session.status === "ended" ? "success" : "light"}>
                {session.status === "ended" ? "Ended" : "Abandoned"}
              </Badge>
            )}
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <Link
            href="/roleplay/history"
            className="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-medium whitespace-nowrap text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:text-gray-400 dark:ring-gray-700 dark:hover:bg-white/[0.03]"
          >
            <List className="h-4 w-4" />
            History
          </Link>
          {!isEnded && (
            <>
              <Button size="sm" variant="outline" startIcon={<RotateCcw className="h-4 w-4" />} onClick={handleRestart} disabled={isRestarting || isEnding}>
                {isRestarting ? "Restarting…" : "Restart"}
              </Button>
              <Button size="sm" variant="outline" startIcon={<PhoneOff className="h-4 w-4" />} onClick={handleEnd} disabled={isEnding || isRestarting || messages.length === 0}>
                {isEnding ? "Ending…" : "End Session"}
              </Button>
            </>
          )}
        </div>
      </div>

      <div ref={scrollRef} className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
        {messages.length === 0 && isOpeningTurn && !openingError && (
          <div className="flex h-full items-center justify-center text-center text-sm text-gray-400 dark:text-gray-500">
            <TypingIndicator />
          </div>
        )}
        {messages.length === 0 && openingError && (
          <div className="flex h-full flex-col items-center justify-center gap-3 text-center text-sm">
            <p className="text-error-500">{openingError}</p>
            <Button size="sm" variant="outline" onClick={requestOpening}>Try again</Button>
          </div>
        )}
        {messages.map((message) => (
          <div key={message.id} className={`flex flex-col ${message.role === "agent" ? "items-end" : "items-start"}`}>
            <div
              className={`max-w-[75%] rounded-2xl px-4 py-2.5 text-sm ${
                message.role === "agent"
                  ? "bg-brand-500 text-white"
                  : "bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-white/90"
              }`}
            >
              <p className="whitespace-pre-wrap">{message.content}</p>
            </div>
            {/* ADR-033 #4 — real-time per-round coaching tip, quick_drill only, shown right under the agent's own turn. */}
            {message.role === "agent" && message.round_feedback && (
              <div className="mt-1.5 flex max-w-[75%] items-start gap-1.5 rounded-lg bg-amber-50 px-3 py-1.5 text-xs text-amber-700 dark:bg-amber-500/10 dark:text-amber-400">
                <Lightbulb className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                <span>{message.round_feedback}</span>
              </div>
            )}
          </div>
        ))}
        {isSending && (
          <div className="flex justify-start">
            <div className="rounded-2xl bg-gray-100 px-2 dark:bg-gray-800">
              <TypingIndicator />
            </div>
          </div>
        )}
        {error && <p className="text-sm text-error-500">{error}</p>}
      </div>

      <div className="border-t border-gray-200 p-4 dark:border-gray-800">
        {isEnded ? (
          <div className="flex items-center justify-center gap-2 py-2 text-sm text-gray-400 dark:text-gray-500">
            <PhoneOff className="h-4 w-4" />
            This session has {session.status === "ended" ? "ended" : "been abandoned"} — no more messages can be sent.
          </div>
        ) : (
          <div className="flex items-end gap-3">
            <textarea
              value={input}
              onChange={(e) => setInput(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === "Enter" && !e.shiftKey) {
                  e.preventDefault();
                  handleSend();
                }
              }}
              placeholder={isOpeningTurn ? "Waiting for the customer to speak first…" : "Type what you'd say to the customer…"}
              rows={2}
              disabled={isSending || isOpeningTurn}
              className="w-full resize-none rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 shadow-theme-xs placeholder:text-gray-400 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 disabled:opacity-50 dark:border-gray-700 dark:text-white/90 dark:placeholder:text-white/30 dark:focus:border-brand-800"
            />
            <Button size="md" onClick={handleSend} disabled={isSending || isOpeningTurn || !input.trim()} startIcon={<PaperPlaneIcon className="h-4 w-4" />}>
              Send
            </Button>
          </div>
        )}
      </div>
    </div>

    {isEnded && (
      <div className="rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-white/[0.03]">
        <h3 className="text-lg font-semibold text-gray-800 dark:text-white/90">Coaching Report</h3>
        {isGeneratingReport && (
          <div className="mt-4 flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
            <TypingIndicator />
            Generating your coaching report…
          </div>
        )}
        {!isGeneratingReport && reportError && (
          <div className="mt-4 space-y-3">
            <p className="text-sm text-error-500">{reportError}</p>
            <Button size="sm" variant="outline" onClick={generateReport}>Try again</Button>
          </div>
        )}
        {!isGeneratingReport && !reportError && hasReport && (
          <div className="mt-4 space-y-5">
            <div className="flex items-center gap-3">
              <span className="text-3xl font-bold text-brand-500">{session.coaching_score}</span>
              <span className="text-sm text-gray-500 dark:text-gray-400">
                Indicative score out of 100 — a training aid, not an official employee assessment.
              </span>
            </div>
            <div>
              <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-gray-300">Strengths</h4>
              <ul className="list-inside list-disc space-y-1 text-sm text-gray-600 dark:text-gray-400">
                {(session.coaching_strengths ?? []).map((item, i) => <li key={i}>{item}</li>)}
              </ul>
            </div>
            <div>
              <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-gray-300">Areas to Improve</h4>
              <ul className="list-inside list-disc space-y-1 text-sm text-gray-600 dark:text-gray-400">
                {(session.coaching_improvement_areas ?? []).map((item, i) => <li key={i}>{item}</li>)}
              </ul>
            </div>
            {(session.coaching_missed_concerns ?? []).length > 0 && (
              <div>
                <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-gray-300">Missed Concerns</h4>
                <ul className="list-inside list-disc space-y-1 text-sm text-gray-600 dark:text-gray-400">
                  {(session.coaching_missed_concerns ?? []).map((item, i) => <li key={i}>{item}</li>)}
                </ul>
              </div>
            )}
            <div>
              <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-gray-300">A Better Response Example</h4>
              <p className="rounded-lg bg-gray-50 p-3 text-sm text-gray-600 dark:bg-white/[0.03] dark:text-gray-400">
                {session.coaching_better_response_example}
              </p>
            </div>
            <div>
              <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-gray-300">Recommended Next Step</h4>
              <p className="text-sm text-gray-600 dark:text-gray-400">{session.coaching_recommended_next_step}</p>
            </div>
          </div>
        )}
      </div>
    )}
    </div>
  );
}
