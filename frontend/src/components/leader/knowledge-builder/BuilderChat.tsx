"use client";

import React, { useEffect, useRef, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import Button from "@/components/ui/button/Button";
import { Sparkles } from "lucide-react";
import { PaperPlaneIcon } from "@/icons/index";
import VoiceRecordButton from "@/components/voice/VoiceRecordButton";
import { ApiError, KnowledgeBuilderMessage, getConversation } from "@/lib/api";

function TypingIndicator() {
  return (
    <span className="inline-flex items-center gap-1 px-1 py-2">
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400 [animation-delay:-0.3s]" />
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400 [animation-delay:-0.15s]" />
      <span className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400" />
    </span>
  );
}

export type BuilderChatConfig = {
  headerTitle: string;
  headerDescription: string;
  emptyStatePlaceholder: string;
  sendTurn: (
    conversationId: number | null,
    message: string
  ) => Promise<{ conversationId: number; message: KnowledgeBuilderMessage }>;
  /** Runs "Generate Draft", persists the result server-side, and returns where to send the leader next. */
  generateDraft: (conversationId: number) => Promise<string>;
};

/**
 * docs/adr.md ADR-035 #5 / ADR-071. Shared shell for both "Teach the
 * Assistant" modes (Knowledge Builder, Scenario Builder) — same
 * non-streaming turn-by-turn chat, same "Generate Draft" affordance, only
 * the copy/API calls/redirect target differ (config). Keeping one
 * implementation rather than two near-identical components, per ADR-071's
 * Rationale (one mental model for the whole surface).
 */
export default function BuilderChat({ config }: { config: BuilderChatConfig }) {
  const router = useRouter();
  const searchParams = useSearchParams();
  const [conversationId, setConversationId] = useState<number | null>(null);
  const [messages, setMessages] = useState<KnowledgeBuilderMessage[]>([]);
  const [input, setInput] = useState("");
  const [isSending, setIsSending] = useState(false);
  const [isGeneratingDraft, setIsGeneratingDraft] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [draftError, setDraftError] = useState<string | null>(null);
  const scrollRef = useRef<HTMLDivElement>(null);

  // BUILD-4's "leader notes" (docs/adr.md ADR-035 #5) — the Knowledge
  // Library edit page links back here via ?conversation={source_conversation_id}
  // to resume/re-read the original chat, same pattern /chat?conversation=
  // already established.
  useEffect(() => {
    const existingConversationId = searchParams.get("conversation");
    if (!existingConversationId) return;
    getConversation(Number(existingConversationId))
      .then((conversation) => {
        setConversationId(conversation.id);
        setMessages(conversation.messages);
      })
      .catch((err) => setError(err instanceof ApiError ? err.message : "Unable to load that conversation."));
  }, [searchParams]);

  useEffect(() => {
    scrollRef.current?.scrollTo({ top: scrollRef.current.scrollHeight, behavior: "smooth" });
  }, [messages, isSending]);

  async function handleSend() {
    const text = input.trim();
    if (!text || isSending) return;

    setInput("");
    setError(null);
    setIsSending(true);
    const optimisticMessage: KnowledgeBuilderMessage = {
      id: -Date.now(),
      role: "agent",
      content: text,
      response_status: null,
      created_at: new Date().toISOString(),
    };
    setMessages((prev) => [...prev, optimisticMessage]);

    try {
      // The route only ever returns the assistant's reply — the agent's own
      // message was already persisted server-side, but re-fetching it just
      // to replace an already-correct optimistic bubble isn't worth a
      // second round-trip; the optimistic bubble stays as the source of
      // truth for that one message.
      const { conversationId: newConversationId, message: assistantMessage } = await config.sendTurn(conversationId, text);
      setConversationId(newConversationId);
      setMessages((prev) => [...prev, assistantMessage]);
    } catch (err) {
      setMessages((prev) => prev.filter((m) => m.id !== optimisticMessage.id));
      setError(err instanceof ApiError ? err.message : "The assistant couldn't respond right now. Please try again.");
      setInput(text);
    } finally {
      setIsSending(false);
    }
  }

  async function handleGenerateDraft() {
    if (!conversationId || isGeneratingDraft) return;
    setDraftError(null);
    setIsGeneratingDraft(true);
    try {
      const redirectTo = await config.generateDraft(conversationId);
      router.push(redirectTo);
    } catch (err) {
      setDraftError(err instanceof ApiError ? err.message : "Could not generate a draft right now. Please try again.");
      setIsGeneratingDraft(false);
    }
  }

  return (
    // ADR-048 — see KnowledgeAssistantChat.tsx's identical comment for the
    // 96px/4rem derivation (real measured mobile header+padding / tab-bar).
    <div className="flex h-[calc(100vh-180px)] max-sm:h-[calc(100vh-96px-4rem-var(--safe-bottom))] flex-col rounded-xl border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
      <div className="flex flex-col gap-2 border-b border-gray-200 px-5 py-4 dark:border-obsidian-outline-variant sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-center gap-2">
          <Sparkles className="h-5 w-5 shrink-0 text-brand-800 dark:text-brand-500" />
          <div>
            <h2 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">{config.headerTitle}</h2>
            <p className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{config.headerDescription}</p>
          </div>
        </div>
        <Button size="sm" startIcon={<Sparkles className="h-4 w-4" />} onClick={handleGenerateDraft} disabled={!conversationId || isGeneratingDraft || isSending}>
          {isGeneratingDraft ? "Generating…" : "Generate Draft"}
        </Button>
      </div>

      <div ref={scrollRef} className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
        {messages.length === 0 && (
          <div className="flex h-full items-center justify-center text-center text-sm text-gray-400 dark:text-obsidian-on-surface-variant">
            {config.emptyStatePlaceholder}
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
              className={`max-w-[75%] rounded-2xl px-4 py-2.5 text-sm ${
                message.role === "agent"
                  ? "bg-brand-500 text-brand-950"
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
        {error && <p className="text-sm text-error-500 dark:text-error-400">{error}</p>}
        {draftError && <p className="text-sm text-error-500 dark:text-error-400">{draftError}</p>}
      </div>

      <div className="border-t border-gray-200 p-4 dark:border-obsidian-outline-variant">
        <div className="flex items-end gap-2">
          <textarea
            value={input}
            onChange={(e) => setInput(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === "Enter" && !e.shiftKey) {
                e.preventDefault();
                handleSend();
              }
            }}
            rows={2}
            placeholder="Type here…"
            className="min-w-0 flex-1 resize-none rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-obsidian-outline-variant dark:text-obsidian-on-surface"
          />
          <VoiceRecordButton
            disabled={isSending}
            onTranscribed={(text) => text && setInput((prev) => (prev ? `${prev} ${text}` : text))}
          />
          <Button
            size="icon-md"
            aria-label="Send"
            startIcon={<PaperPlaneIcon />}
            onClick={handleSend}
            disabled={isSending || !input.trim()}
          >
            {null}
          </Button>
        </div>
      </div>
    </div>
  );
}
