"use client";

import React, { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import Button from "@/components/ui/button/Button";
import { AlertIcon, ChatIcon, CopyIcon, ListIcon, PaperPlaneIcon } from "@/icons/index";
import { ExternalLink, Globe, Sparkles, ThumbsDown, ThumbsUp } from "lucide-react";
import VoiceRecordButton from "@/components/voice/VoiceRecordButton";
import { Streamdown } from "streamdown";
import { ChatMessage, useKnowledgeAssistantChat } from "@/hooks/useKnowledgeAssistantChat";
import { DisambiguationOption, fetchFollowUpSuggestions } from "@/lib/chat/client";
import { getAgentFacingSettings } from "@/lib/api";
import RenewalDeadlineCheck from "./RenewalDeadlineCheck";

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
  const { messages, isSending, error, usageStatus, sendMessage, sendWebSearch, newChat, loadConversation, giveFeedback, dismissDisambiguation } =
    useKnowledgeAssistantChat();
  const [input, setInput] = useState("");
  const [copiedId, setCopiedId] = useState<string | null>(null);
  const [complianceReminder, setComplianceReminder] = useState(DEFAULT_COMPLIANCE_REMINDER);
  // docs/adr.md ADR-037 Slice 1 / ADR-080 follow-up — the org's single
  // authoritative language setting, needed client-side only for "None of
  // these" (dismissDisambiguation) fixed-text selection; the real answer's
  // language is decided server-side (completion.ts), this is unrelated to
  // that. Reuses the same /api/system-settings call already made below for
  // the compliance reminder — no extra request.
  const [orgLanguage, setOrgLanguage] = useState("ms");
  // docs/adr.md ADR-087 #6 — leader-controlled toggle for web search fallback.
  const [enableWebSearch, setEnableWebSearch] = useState(true);
  const scrollRef = useRef<HTMLDivElement>(null);
  const searchParams = useSearchParams();
  // docs/adr.md ADR-081 — dynamic follow-up suggestions, keyed by the
  // message id they belong to so a suggestion never lingers under a
  // different (later) message once the agent keeps chatting.
  const [followUps, setFollowUps] = useState<{ forMessageId: string; suggestions: string[] } | null>(null);
  const followUpAttempted = useRef<Set<string>>(new Set());

  useEffect(() => {
    getAgentFacingSettings()
      .then((settings) => {
        if (settings.compliance_reminder_text) setComplianceReminder(settings.compliance_reminder_text);
        if (settings.enabled_languages?.[0]) setOrgLanguage(settings.enabled_languages[0]);
        if (typeof settings.enable_web_search_fallback === "boolean") setEnableWebSearch(settings.enable_web_search_fallback);
      })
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
    // docs/adr.md ADR-081 — suggestions pop in after `messages` has already
    // settled (a separate async fetch, Decision #1), so without `followUps`
    // here too they can land below the fold with nothing telling the agent
    // to scroll down (same class of gap as ADR-074's flagged draft-error
    // auto-scroll miss).
  }, [messages, followUps]);

  function handleSend(text: string) {
    setInput("");
    void sendMessage(text);
  }

  // docs/adr.md ADR-080 #3 — the agent picked a disambiguation option;
  // `option.label` becomes the agent-bubble text (a natural, transparent
  // transcript entry), and the identity fields let the server re-fetch the
  // real chunk content itself rather than trusting anything from here.
  function handleSelectDisambiguationOption(option: DisambiguationOption, disambiguationMessageId: number) {
    void sendMessage(option.label, {
      disambiguation: {
        selectedChunk: { id: option.id, knowledge_version_id: option.knowledge_version_id, chunk_source_field: option.chunk_source_field, chunk_index: option.chunk_index },
        disambiguationMessageId,
      },
    });
  }

  // docs/adr.md ADR-087 #1 — the agent opted into web search fallback
  // after getting an insufficient reply.
  function handleWebSearchClick(message: ChatMessage) {
    const messageIdx = messages.findIndex((m) => m.id === message.id);
    const precedingAgentMessage = messageIdx > 0 ? messages[messageIdx - 1] : null;
    const questionText = precedingAgentMessage?.content || "";
    if (questionText && message.dbId) {
      sendWebSearch(questionText, message.dbId);
    }
  }

  function handleCopy(id: string, content: string) {
    navigator.clipboard.writeText(content).then(() => {
      setCopiedId(id);
      setTimeout(() => setCopiedId(null), 1500);
    });
  }

  const lastMessage = messages[messages.length - 1];
  // docs/adr.md ADR-080/ADR-081 Decision #10 — previously fired for ANY
  // status='done' assistant message (canned/blocked/insufficient/
  // disambiguation included), which read as broken once disambiguation's
  // own options row sat right above these unrelated generic suggestions.
  // Gate to a real completed answer only — also the trigger condition for
  // fetching dynamic follow-ups below (no separate gate).
  const showFollowUps = lastMessage?.role === "assistant" && lastMessage.status === "done" && lastMessage.responseStatus === "answered" && !isSending;

  // docs/adr.md ADR-081 Decision #1/#10 — fires once per message id, after
  // the answer is fully done (never blocks/delays the answer itself).
  // `followUpAttempted` guards against a duplicate fetch if this effect
  // re-runs before the first fetch resolves (e.g. React StrictMode's
  // double-invoke in dev). Silent on failure — fetchFollowUpSuggestions
  // itself never throws, just resolves to [] (ADR-081 #7).
  useEffect(() => {
    if (!showFollowUps || !lastMessage) return;
    if (followUpAttempted.current.has(lastMessage.id)) return;
    followUpAttempted.current.add(lastMessage.id);

    const question = messages[messages.length - 2]?.content ?? "";
    const answer = lastMessage.content;

    fetchFollowUpSuggestions(question, answer).then((suggestions) => {
      setFollowUps({ forMessageId: lastMessage.id, suggestions });
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [showFollowUps, lastMessage?.id]);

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
          <RenewalDeadlineCheck language={orgLanguage} />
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
          <div key={message.id} className="flex flex-col gap-1.5">
            <div className={`flex items-end gap-2 ${message.role === "agent" ? "justify-end" : "justify-start"}`}>
              {message.role === "assistant" && (
                <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-500">
                  <Sparkles className="h-3.5 w-3.5 text-brand-950" />
                </div>
              )}
              <div
                className={`group relative rounded-2xl px-4 py-2.5 text-sm ${
                  message.role === "agent"
                    ? "max-w-[75%] bg-brand-500 text-brand-950"
                    : // Assistant bubble gets more room than the user's own
                      // short questions — GFM tables the LLM returns need
                      // the width, or every 3-column table forces the
                      // fullscreen expand just to read a short answer.
                      "max-w-[90%] bg-gray-100 text-gray-800 dark:bg-obsidian-surface-container-high dark:text-obsidian-on-surface"
                }`}
              >
                {message.role === "assistant" && message.status === "streaming" && message.content === "" ? (
                  <TypingIndicator />
                ) : message.role === "assistant" ? (
                  <>
                    {/* docs/adr.md ADR-087 #1 — Banner indicating web search origin */}
                    {message.responseStatus === "web_search_answered" && (
                      <div className="mb-2.5 flex items-center gap-1.5 rounded-lg border border-amber-300 bg-amber-50 px-2.5 py-1 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                        <Globe className="h-3.5 w-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                        <span>Dijana dari Carian Web Luar (Bukan Polisi Rasmi Agensi)</span>
                      </div>
                    )}
                    {/* Markdown feel to match ChatGPT/Gemini — bold, lists, and
                        tables the LLM outputs as GFM syntax now actually render
                        instead of showing raw `**`/`|` characters. Streamdown
                        (not plain react-markdown) because this bubble streams
                        token-by-token and needs to render incomplete markdown
                        without flicker mid-stream. */}
                    <Streamdown mode={message.status === "streaming" ? "streaming" : "static"}>{message.content}</Streamdown>
                    {message.warning && <p role="alert" className="mt-2 text-xs text-error-500 dark:text-error-400">{message.warning}</p>}
                    {/* docs/adr.md ADR-087 #1 — Citations / web search sources */}
                    {message.status === "done" && message.webSearchSources && message.webSearchSources.length > 0 && (
                      <div className="mt-2.5 flex flex-wrap items-center gap-1.5 border-t border-gray-200/60 pt-2 text-xs text-gray-500 dark:border-obsidian-outline-variant/60">
                        <span className="font-medium text-gray-600 dark:text-obsidian-on-surface">Sumber:</span>
                        {message.webSearchSources.map((source, idx) => (
                          <a
                            key={idx}
                            href={source.url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1 rounded-md border border-gray-200 bg-white px-2 py-0.5 text-xs text-brand-700 hover:border-brand-400 hover:text-brand-900 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-brand-300 dark:hover:bg-obsidian-surface-container-high"
                          >
                            <ExternalLink className="h-3 w-3" />
                            <span className="max-w-[150px] truncate">{source.title}</span>
                          </a>
                        ))}
                      </div>
                    )}
                  </>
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
                    {message.dbId && !message.warning && (
                      <MessageFeedbackControls message={message} onFeedback={(type, reason) => giveFeedback(message.id, type, reason)} />
                    )}
                  </div>
                )}
              </div>
            </div>

            {/* docs/adr.md ADR-087 #1 — Opt-in Web Search Fallback button on insufficient turn */}
            {message.role === "assistant" &&
              message.status === "done" &&
              message.responseStatus === "insufficient" &&
              enableWebSearch && (
                <div className="pl-9 pt-0.5">
                  <button
                    onClick={() => handleWebSearchClick(message)}
                    disabled={isSending || !message.dbId}
                    className="inline-flex items-center gap-1.5 rounded-xl border border-amber-300 bg-amber-50/80 px-3 py-1.5 text-xs font-medium text-amber-900 hover:bg-amber-100 disabled:opacity-50 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20"
                  >
                    <Globe className="h-3.5 w-3.5 text-amber-700 dark:text-amber-400" />
                    Cari di Web Luar
                  </button>
                </div>
              )}

            {/* docs/adr.md ADR-080 #2/#3/#5 — below the bubble (not inside
                it, and not the CHAT-11 follow-up spot below — this is
                per-message, ADR-081's is only ever the last message, and
                response_status is mutually exclusive between the two so
                they never compete for the same message). pl-9 aligns the
                grid under the bubble's start (avatar w-7 + gap-2).

                Mobile-first responsive column count (grid-cols-1 →
                sm:grid-cols-2 → lg:grid-cols-3) — this product's agents use
                it mostly on phone/tablet, not desktop, so a fixed 3-column
                grid left labels truncated to near-unreadable on a phone
                width. No `truncate` either — labels wrap (pill height grows
                instead of hiding text); losing information the agent needs
                to pick correctly matters more than perfectly even row
                heights. rounded-xl (not rounded-full) since a fully pill
                shape reads oddly once a label wraps to 2-3 lines. */}
            {message.role === "assistant" &&
              message.status === "done" &&
              message.responseStatus === "disambiguation" &&
              message.disambiguationOptions &&
              message.disambiguationOptions.length > 0 && (
                <div className="grid grid-cols-1 gap-1.5 pl-9 sm:grid-cols-2 lg:grid-cols-3">
                  {message.disambiguationOptions.map((option) => (
                    <button
                      key={option.id}
                      onClick={() => message.dbId && handleSelectDisambiguationOption(option, message.dbId)}
                      disabled={isSending || !message.dbId}
                      className="rounded-xl border border-brand-300 bg-white px-3 py-1.5 text-left text-xs text-brand-800 hover:bg-brand-50 disabled:opacity-50 dark:border-brand-500/30 dark:bg-obsidian-surface-container dark:text-brand-300 dark:hover:bg-obsidian-surface-container-high"
                    >
                      {option.label}
                    </button>
                  ))}
                  <button
                    onClick={() => dismissDisambiguation(message.id, orgLanguage)}
                    disabled={isSending}
                    className="rounded-xl border border-transparent px-3 py-1.5 text-left text-xs text-gray-400 hover:underline disabled:opacity-50 dark:text-obsidian-on-surface-variant"
                  >
                    None of these
                  </button>
                </div>
              )}
          </div>
        ))}

        {/* docs/adr.md ADR-081 — dynamic, LLM-generated follow-up prompts
            after a completed answer (replaces CHAT-11's static array).
            Pop-in only, no loading skeleton (Decision #8) — the pills
            simply aren't here yet, then they are. */}
        {showFollowUps && followUps?.forMessageId === lastMessage?.id && followUps.suggestions.length > 0 && (
          <div className="flex flex-wrap gap-2 pl-1">
            {followUps.suggestions.map((suggestion, i) => (
              <button
                key={i}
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
