"use client";

import React, { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import Button from "@/components/ui/button/Button";
import { AlertIcon, ChatIcon, CopyIcon, ListIcon, PaperPlaneIcon } from "@/icons/index";
import { Sparkles, ThumbsDown, ThumbsUp } from "lucide-react";
import VoiceRecordButton from "@/components/voice/VoiceRecordButton";
import { ChatMessage, useKnowledgeAssistantChat } from "@/hooks/useKnowledgeAssistantChat";
import { getComplianceReminder } from "@/lib/api";

const FOLLOW_UP_SUGGESTIONS = ["Can you give an example?", "What if the customer pushes back on this?", "Explain that more simply."];

// CHAT-14 — shown whenever the organization hasn't customized its own
// reminder text (no Settings UI to do so until Phase 8, docs/adr.md
// ADR-023 #11). Deliberately generic, not insurance-specific, since this
// codebase stays vertical-agnostic (ADR-008).
const DEFAULT_COMPLIANCE_REMINDER =
  "Reminder: only share customer information as permitted by your organization's policy, and verify sensitive details independently before acting on them.";

/**
 * CONV-4/5 — thumbs Helpful/Not-Helpful plus a "report incorrect" flag with
 * an optional reason. Disabled (dbId null) until the server round-trip
 * resolves — feedback needs the real Laravel message id, not the client key.
 */
function MessageFeedbackControls({ message, onFeedback }: { message: ChatMessage; onFeedback: (type: "helpful" | "not_helpful" | "incorrect", reason?: string) => void }) {
  const [showReasonInput, setShowReasonInput] = useState(false);
  const [reason, setReason] = useState("");

  if (showReasonInput) {
    return (
      <div className="mt-1.5 flex basis-full items-center gap-2">
        <input
          autoFocus
          value={reason}
          onChange={(e) => setReason(e.target.value)}
          placeholder="What's wrong with this answer? (optional)"
          className="h-8 w-64 rounded-md border border-gray-300 bg-transparent px-2 text-xs text-gray-800 focus:border-brand-300 focus:outline-hidden dark:border-obsidian-outline-variant dark:text-obsidian-on-surface"
        />
        <button
          onClick={() => {
            onFeedback("incorrect", reason || undefined);
            setShowReasonInput(false);
          }}
          className="text-xs font-medium text-brand-800 dark:text-brand-500 hover:underline"
        >
          Submit
        </button>
        <button onClick={() => setShowReasonInput(false)} className="text-xs text-gray-400 hover:underline">
          Cancel
        </button>
      </div>
    );
  }

  return (
    <>
      <button
        onClick={() => onFeedback("helpful")}
        className={`flex items-center gap-1 hover:text-success-500 ${message.feedback === "helpful" ? "text-success-500" : ""}`}
        title="Helpful"
        aria-label="Mark answer as helpful"
      >
        <ThumbsUp className="h-3.5 w-3.5" />
      </button>
      <button
        onClick={() => onFeedback("not_helpful")}
        className={`flex items-center gap-1 hover:text-error-500 ${message.feedback === "not_helpful" ? "text-error-500" : ""}`}
        title="Not helpful"
        aria-label="Mark answer as not helpful"
      >
        <ThumbsDown className="h-3.5 w-3.5" />
      </button>
      <button
        onClick={() => setShowReasonInput(true)}
        className={`flex items-center gap-1 hover:text-warning-500 ${message.feedback === "incorrect" ? "text-warning-500" : ""}`}
        title="Report incorrect"
        aria-label="Report answer as incorrect"
      >
        <AlertIcon className="h-3.5 w-3.5" />
        Report incorrect
      </button>
    </>
  );
}

function TypingIndicator() {
  return (
    <span className="inline-flex items-center gap-1 px-1 py-2">
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400 [animation-delay:-0.3s]" />
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400 [animation-delay:-0.15s]" />
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400" />
    </span>
  );
}

export default function KnowledgeAssistantChat() {
  const { messages, isSending, error, usageStatus, sendMessage, newChat, loadConversation, giveFeedback } = useKnowledgeAssistantChat();
  const [input, setInput] = useState("");
  const [copiedId, setCopiedId] = useState<string | null>(null);
  const [complianceReminder, setComplianceReminder] = useState(DEFAULT_COMPLIANCE_REMINDER);
  const scrollRef = useRef<HTMLDivElement>(null);
  const searchParams = useSearchParams();

  useEffect(() => {
    getComplianceReminder()
      .then((text) => text && setComplianceReminder(text))
      .catch(() => {});
  }, []);

  // CONV-2 "open" — /chat?conversation={id} (linked from the history list)
  // resumes that conversation instead of starting a blank one.
  useEffect(() => {
    const conversationId = searchParams.get("conversation");
    if (conversationId) loadConversation(Number(conversationId));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams]);

  // HOME-3 — /chat?prompt=... (linked from the agent home dashboard's
  // quick-start prompts) prefills the input rather than auto-sending, so
  // the agent can review/edit before it goes out.
  useEffect(() => {
    const prompt = searchParams.get("prompt");
    if (prompt) setInput(prompt);
  }, [searchParams]);

  useEffect(() => {
    scrollRef.current?.scrollTo({ top: scrollRef.current.scrollHeight, behavior: "smooth" });
  }, [messages]);

  function handleSend(text: string) {
    setInput("");
    void sendMessage(text);
  }

  function handleCopy(id: string, content: string) {
    navigator.clipboard.writeText(content).then(() => {
      setCopiedId(id);
      setTimeout(() => setCopiedId(null), 1500);
    });
  }

  const lastMessage = messages[messages.length - 1];
  const showFollowUps = lastMessage?.role === "assistant" && lastMessage.status === "done" && !isSending;

  return (
    // ADR-048 — below `sm` this box needs its own budget, not the desktop
    // "180px" one (that assumes a taller desktop header + md:p-6). Real
    // measured mobile numbers: AppHeader's mobile row ~72px + this page's
    // own p-4 top padding 16px + 8px breathing room = 96px above the box;
    // 4rem + --safe-bottom (globals.css) is the same bottom-tab-bar
    // reservation used by (admin)/layout.tsx's own pb-[...], kept identical
    // here so the box's bottom edge and the tab bar's top edge line up.
    <div className="flex h-[calc(100vh-180px)] max-sm:h-[calc(100vh-96px-4rem-var(--safe-bottom))] flex-col rounded-xl border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="flex flex-col gap-3 border-b border-gray-200 px-5 py-4 dark:border-obsidian-outline-variant sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-center gap-2">
          <ChatIcon className="h-5 w-5 shrink-0 text-brand-800 dark:text-brand-500" />
          <h2 className="text-lg font-semibold whitespace-nowrap text-gray-800 dark:text-obsidian-on-surface">Knowledge Assistant</h2>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <Link
            href="/chat/history"
            className="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-medium whitespace-nowrap text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:text-obsidian-on-surface-variant dark:ring-obsidian-outline-variant dark:hover:bg-obsidian-surface-container-high"
          >
            <ListIcon className="h-4 w-4" />
            History
          </Link>
          <Button size="sm" variant="outline" className="whitespace-nowrap" onClick={newChat} disabled={messages.length === 0}>
            New Chat
          </Button>
        </div>
      </div>

      {/* docs/adr.md ADR-032 #3 — non-numeric heads-up once the org's chat
          pool crosses 80%; 'blocked' isn't shown here separately since the
          assistant's own reply already says the limit is reached. */}
      {usageStatus === "warning" && (
        <div className="flex items-center gap-2 border-b border-warning-200 bg-warning-50 px-5 py-2 text-xs text-warning-700 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-400">
          <AlertIcon className="h-3.5 w-3.5 shrink-0" />
          Usage is running high this month — contact your leader if you hit a limit.
        </div>
      )}

      <div ref={scrollRef} className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
        {messages.length === 0 && (
          <div className="flex h-full items-center justify-center text-center text-sm text-gray-400 dark:text-obsidian-on-surface-variant">
            Ask me anything about your products, policies, or how to handle a customer scenario.
          </div>
        )}
        {messages.map((message) => (
          <div key={message.id} className={`flex items-end gap-2 ${message.role === "agent" ? "justify-end" : "justify-start"}`}>
            {message.role === "assistant" && (
              <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-500">
                <Sparkles className="h-3.5 w-3.5 text-brand-950" />
              </div>
            )}
            <div
              className={`group relative max-w-[75%] rounded-2xl px-4 py-2.5 text-sm ${
                message.role === "agent"
                  ? "bg-brand-500 text-brand-950"
                  : "bg-gray-100 text-gray-800 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface"
              }`}
            >
              {message.role === "assistant" && message.status === "streaming" && message.content === "" ? (
                <TypingIndicator />
              ) : (
                <p className="whitespace-pre-wrap">{message.content}</p>
              )}
              {message.role === "assistant" && message.status === "done" && message.content && (
                <div className="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-gray-400 dark:text-obsidian-on-surface-variant">
                  <button
                    onClick={() => handleCopy(message.id, message.content)}
                    aria-label="Copy answer to clipboard"
                    className="flex items-center gap-1 transition hover:text-gray-600 dark:hover:text-obsidian-on-surface"
                  >
                    <CopyIcon className="h-3.5 w-3.5" />
                    {copiedId === message.id ? "Copied" : "Copy"}
                  </button>
                  {message.dbId && (
                    <MessageFeedbackControls message={message} onFeedback={(type, reason) => giveFeedback(message.id, type, reason)} />
                  )}
                </div>
              )}
            </div>
          </div>
        ))}

        {/* CHAT-11 — suggested follow-up prompts after a completed answer. */}
        {showFollowUps && (
          <div className="flex flex-wrap gap-2 pl-1">
            {FOLLOW_UP_SUGGESTIONS.map((suggestion) => (
              <button
                key={suggestion}
                onClick={() => handleSend(suggestion)}
                className="rounded-full border border-gray-200 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-50 dark:border-brand-500/30 dark:text-brand-300 dark:hover:bg-obsidian-surface-container-high"
              >
                {suggestion}
              </button>
            ))}
          </div>
        )}

        {error && <p className="text-sm text-error-500 dark:text-error-400">{error}</p>}
      </div>

      <div className="border-t border-gray-200 p-4 dark:border-obsidian-outline-variant">
        <div className="flex items-end gap-2">
          <textarea
            aria-label="Type a question"
            value={input}
            onChange={(e) => setInput(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === "Enter" && !e.shiftKey) {
                e.preventDefault();
                handleSend(input);
              }
            }}
            placeholder="Type a question…"
            rows={2}
            disabled={isSending}
            className="min-w-0 flex-1 resize-none rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 shadow-theme-xs placeholder:text-gray-400 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 disabled:opacity-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface dark:placeholder:text-obsidian-on-surface-variant/50 dark:focus:border-brand-500"
          />
          <VoiceRecordButton
            disabled={isSending}
            onTranscribed={(text) => text && setInput((prev) => (prev ? `${prev} ${text}` : text))}
          />
          <Button
            size="icon-md"
            aria-label="Send"
            onClick={() => handleSend(input)}
            disabled={isSending || !input.trim()}
            startIcon={<PaperPlaneIcon className="h-4 w-4" />}
          >
            {null}
          </Button>
        </div>
        {/* CHAT-14 — org-configurable (docs/adr.md ADR-023 #11), falls back
            to a platform-default string when not customized. */}
        <p className="mt-2 text-xs text-gray-400 dark:text-obsidian-on-surface-variant">{complianceReminder}</p>
      </div>
    </div>
  );
}
