"use client";

import React, { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import {
  reconcileRoleplayMessages, roleplaySendIdentity, ROLEPLAY_MESSAGE_MAX_LENGTH,
  type PendingRoleplayTurn,
} from "@/lib/roleplay/turnIdentity";
import Button from "@/components/ui/button/Button";
import Badge from "@/components/ui/badge/Badge";
import { Drama, List, PhoneOff, RotateCcw, UserRound } from "lucide-react";
import { PaperPlaneIcon } from "@/icons/index";
import VoiceRecordButton from "@/components/voice/VoiceRecordButton";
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
 * ROLE-1..11 (docs/prd.md §8.5), docs/adr.md ADR-026, ADR-039. Two modes on
 * this one screen:
 *
 * - full_scenario: AI plays the simulated customer; End + coaching report.
 * - on_the_spot: AI plays a COACH (ADR-039) helping with a real situation;
 *   End manually with no coaching report — the transcript is the deliverable.
 *
 * Repeat (ROLE-11) is the history page's job (RoleplayHistoryManager),
 * reusing createRoleplaySession the same way this screen's "Start" button
 * does. Non-streaming (sendRoleplayTurn resolves with the full reply at
 * once, ADR-026 #5's synchronous-flow reasoning applied to turns too) — a
 * typing indicator covers the wait instead of a token-by-token stream.
 *
 * The customer/coach speaks first (2026-08-07): a freshly-started session
 * with no messages yet auto-triggers generateRoleplayOpening() once, so the
 * agent always has something concrete to react to rather than an empty box.
 */
export default function RoleplaySessionChat({ sessionId }: { sessionId: number }) {
  const router = useRouter();
  const [session, setSession] = useState<RoleplaySession | null>(null);
  const [messages, setMessages] = useState<RoleplayMessage[]>([]);
  const [input, setInput] = useState("");
  const [isLoading, setIsLoading] = useState(true);
  const [isSending, setIsSending] = useState(false);
  const sendingRef = useRef(false);
  const [pendingTurn, setPendingTurn] = useState<PendingRoleplayTurn | null>(null);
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
        setPendingTurn(s.pending_turn ?? null);
        setInput(s.pending_turn?.message ?? "");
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
      const openingMessage = await generateRoleplayOpening(sessionId);
      setMessages((prev) => (prev.length === 0 ? [openingMessage] : prev));
    } catch (err) {
      setOpeningError(err instanceof ApiError ? err.message : "The customer couldn't start the conversation right now.");
    } finally {
      setIsOpeningTurn(false);
    }
  }

  useEffect(() => {
    if (isLoading || !session || session.status !== "active" || session.pending_turn || messages.length > 0) return;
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
    if (!text || text.length > ROLEPLAY_MESSAGE_MAX_LENGTH || sendingRef.current ||
      isOpeningTurn || isEnding || isRestarting) return;
    sendingRef.current = true;
    const attempt = roleplaySendIdentity(pendingTurn, text);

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
      const { agent_message, customer_message } = await sendRoleplayTurn(sessionId, attempt.message, attempt.id);
      setMessages((prev) => reconcileRoleplayMessages(
        prev.filter((m) => m.id !== optimisticAgentMessage.id), [agent_message, customer_message],
      ));
      setPendingTurn(null);
    } catch (err) {
      setMessages((prev) => prev.filter((m) => m.id !== optimisticAgentMessage.id));
      setError(err instanceof ApiError ? err.message : "The customer couldn't respond right now. Please try again.");
      setInput(attempt.message);
      setPendingTurn(attempt);
    } finally {
      sendingRef.current = false;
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
    if (isEnding || sendingRef.current) return;
    setIsEnding(true);
    setError(null);
    try {
      const ended = await endRoleplaySession(sessionId);
      setSession(ended);
      // ADR-039 #9 — coaching report only for full_scenario. On-the-Spot
      // ends without one (the transcript is the deliverable).
      if (ended.mode === "full_scenario") {
        await generateReport();
      }
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Could not end this session. Please try again.");
    } finally {
      setIsEnding(false);
    }
  }

  async function handleRestart() {
    if (isRestarting || sendingRef.current) return;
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
      <div className="flex h-[calc(100vh-180px)] max-sm:h-[calc(100vh-96px-4rem-var(--safe-bottom))] items-center justify-center rounded-xl border border-gray-200 bg-white text-sm text-gray-400 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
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
  const isOnTheSpot = session.mode === "on_the_spot";
  const retryingDraft = !!pendingTurn && pendingTurn.message === input.trim();

  return (
    <div className="space-y-6">
    {/* ADR-048 — see KnowledgeAssistantChat.tsx's identical comment for the
        96px/4rem derivation (real measured mobile header+padding / tab-bar). */}
    <div className="flex h-[calc(100vh-180px)] max-sm:h-[calc(100vh-96px-4rem-var(--safe-bottom))] flex-col rounded-xl border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="flex flex-col gap-2 border-b border-gray-200 px-5 py-4 dark:border-obsidian-outline-variant sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div className="flex items-center gap-2">
            {isOnTheSpot ? (
              <UserRound className="h-5 w-5 shrink-0 text-brand-800 dark:text-brand-500" />
            ) : (
              <Drama className="h-5 w-5 shrink-0 text-brand-800 dark:text-brand-500" />
            )}
            <h2 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">
              {isOnTheSpot ? "On-the-Spot Coaching" : session.scenario_title}
            </h2>
          </div>
          <div className="mt-2 flex flex-wrap items-center gap-2">
            {isOnTheSpot ? (
              <Badge size="sm" color="warning">On-the-Spot</Badge>
            ) : (
              <>
                <Badge size="sm" color="primary">{session.training_type_name ?? "—"}</Badge>
                <Badge size="sm" color="light">{session.customer_personality}</Badge>
                <Badge size="sm" color="light">
                  {session.difficulty ? session.difficulty.charAt(0).toUpperCase() + session.difficulty.slice(1) : "—"}
                </Badge>
              </>
            )}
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
            className="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-medium whitespace-nowrap text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:text-obsidian-on-surface-variant dark:ring-obsidian-outline-variant dark:hover:bg-obsidian-surface-container-high"
          >
            <List className="h-4 w-4" />
            History
          </Link>
          {!isEnded && (
            <>
              <Button size="sm" variant="outline" startIcon={<RotateCcw className="h-4 w-4" />} onClick={handleRestart} disabled={isRestarting || isEnding || isSending}>
                {isRestarting ? "Restarting…" : "Restart"}
              </Button>
              <Button size="sm" variant="outline" startIcon={<PhoneOff className="h-4 w-4" />} onClick={handleEnd} disabled={isEnding || isRestarting || isSending || messages.length === 0}>
                {isEnding ? "Ending…" : "End Session"}
              </Button>
            </>
          )}
        </div>
      </div>

      <div ref={scrollRef} className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
        {messages.length === 0 && isOpeningTurn && !openingError && (
          <div className="flex h-full items-center justify-center text-center text-sm text-gray-400 dark:text-obsidian-on-surface-variant">
            <TypingIndicator />
          </div>
        )}
        {messages.length === 0 && openingError && (
          <div className="flex h-full flex-col items-center justify-center gap-3 text-center text-sm">
            <p className="text-error-500 dark:text-error-400">{openingError}</p>
            <Button size="sm" variant="outline" onClick={requestOpening}>Try again</Button>
          </div>
        )}
        {messages.map((message) => (
          <div key={message.id} className={`flex items-end gap-2 ${message.role === "agent" ? "justify-end" : "justify-start"}`}>
            {message.role !== "agent" && (
              <div
                className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full ${
                  message.role === "coach" ? "bg-amber-500/20" : "bg-brand-500"
                }`}
              >
                {message.role === "coach" ? (
                  <UserRound className="h-3.5 w-3.5 text-amber-600 dark:text-amber-400" />
                ) : (
                  <Drama className="h-3.5 w-3.5 text-brand-950" />
                )}
              </div>
            )}
            <div
              className={`max-w-[75%] rounded-2xl px-4 py-2.5 text-sm ${
                message.role === "agent"
                  ? "bg-brand-500 text-brand-950"
                  : message.role === "coach"
                    ? "bg-amber-50 text-gray-800 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-obsidian-on-surface dark:ring-amber-500/30"
                    : "bg-gray-100 text-gray-800 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface"
              }`}
            >
              <p className="whitespace-pre-wrap">{message.content}</p>
            </div>
          </div>
        ))}
        {isSending && (
          <div className="flex justify-start">
            <div className="rounded-2xl bg-gray-100 px-2 dark:bg-obsidian-surface-container-high">
              <TypingIndicator />
            </div>
          </div>
        )}
        {error && <p role="alert" className="text-sm text-error-500 dark:text-error-400">{error}</p>}
        {!error && !isEnded && !isSending && retryingDraft && (
          <p role="status" className="text-sm text-gray-500 dark:text-obsidian-on-surface-variant">
            Your last send is still pending. Retry the message to continue.
          </p>
        )}
      </div>

      <div className="border-t border-gray-200 p-4 dark:border-obsidian-outline-variant">
        {isEnded ? (
          <div className="flex items-center justify-center gap-2 py-2 text-sm text-gray-400 dark:text-obsidian-on-surface-variant">
            <PhoneOff className="h-4 w-4" />
            This session has {session.status === "ended" ? "ended" : "been abandoned"} — no more messages can be sent.
          </div>
        ) : (
          <div className="flex items-end gap-2">
            <textarea
              aria-label="Type your reply to the customer"
              value={input}
              onChange={(e) => setInput(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === "Enter" && !e.shiftKey) {
                  e.preventDefault();
                  handleSend();
                }
              }}
              placeholder={isOpeningTurn ? "Waiting for the customer to speak first…" : isOnTheSpot ? "Type what you'd say to the customer…" : "Type what you'd say to the customer…"}
              rows={2}
              maxLength={ROLEPLAY_MESSAGE_MAX_LENGTH}
              disabled={isSending || isOpeningTurn || isEnding || isRestarting}
              className="min-w-0 flex-1 resize-none rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 shadow-theme-xs placeholder:text-gray-400 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 disabled:opacity-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface dark:placeholder:text-obsidian-on-surface-variant/50 dark:focus:border-brand-500"
            />
            <VoiceRecordButton
              disabled={isSending || isOpeningTurn || isEnding || isRestarting}
              onTranscribed={(text) => text && setInput((prev) => (prev ? `${prev} ${text}` : text))}
            />
            <Button
              size="icon-md"
              aria-label={retryingDraft ? "Retry message" : "Send"}
              onClick={handleSend}
              disabled={isSending || isOpeningTurn || isEnding || isRestarting || !input.trim() || input.trim().length > ROLEPLAY_MESSAGE_MAX_LENGTH}
              startIcon={<PaperPlaneIcon className="h-4 w-4" />}
            >
              {null}
            </Button>
          </div>
        )}
      </div>
    </div>

    {isEnded && session.mode === "full_scenario" && (
      <div className="rounded-xl border border-gray-200 bg-white p-6 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <h3 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Coaching Report</h3>
        {isGeneratingReport && (
          <div className="mt-4 flex items-center gap-2 text-sm text-gray-500 dark:text-obsidian-on-surface-variant">
            <TypingIndicator />
            Generating your coaching report…
          </div>
        )}
        {!isGeneratingReport && reportError && (
          <div className="mt-4 space-y-3">
            <p className="text-sm text-error-500 dark:text-error-400">{reportError}</p>
            <Button size="sm" variant="outline" onClick={generateReport}>Try again</Button>
          </div>
        )}
        {!isGeneratingReport && !reportError && hasReport && (
          <div className="mt-4 space-y-5">
            <div className="flex items-center gap-3">
              <span className="text-3xl font-bold text-brand-800 dark:text-brand-500">{session.coaching_score}</span>
              <span className="text-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                Indicative score out of 100 — a training aid, not an official employee assessment.
              </span>
            </div>
            <div>
              <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-obsidian-on-surface">Strengths</h4>
              <ul className="list-inside list-disc space-y-1 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">
                {(session.coaching_strengths ?? []).map((item, i) => <li key={i}>{item}</li>)}
              </ul>
            </div>
            <div>
              <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-obsidian-on-surface">Areas to Improve</h4>
              <ul className="list-inside list-disc space-y-1 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">
                {(session.coaching_improvement_areas ?? []).map((item, i) => <li key={i}>{item}</li>)}
              </ul>
            </div>
            {(session.coaching_missed_concerns ?? []).length > 0 && (
              <div>
                <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-obsidian-on-surface">Missed Concerns</h4>
                <ul className="list-inside list-disc space-y-1 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">
                  {(session.coaching_missed_concerns ?? []).map((item, i) => <li key={i}>{item}</li>)}
                </ul>
              </div>
            )}
            <div>
              <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-obsidian-on-surface">A Better Response Example</h4>
              <p className="rounded-lg bg-gray-50 p-3 text-sm text-gray-600 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface-variant">
                {session.coaching_better_response_example}
              </p>
            </div>
            <div>
              <h4 className="mb-1.5 text-sm font-semibold text-gray-700 dark:text-obsidian-on-surface">Recommended Next Step</h4>
              <p className="text-sm text-gray-600 dark:text-obsidian-on-surface-variant">{session.coaching_recommended_next_step}</p>
            </div>
          </div>
        )}
      </div>
    )}
    </div>
  );
}
