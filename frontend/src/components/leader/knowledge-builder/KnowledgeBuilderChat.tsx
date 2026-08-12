"use client";

import React, { useEffect, useRef, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import Button from "@/components/ui/button/Button";
import { Sparkles } from "lucide-react";
import { PaperPlaneIcon } from "@/icons/index";
import VoiceRecordButton from "@/components/voice/VoiceRecordButton";
import {
  ApiError,
  KnowledgeBuilderMessage,
  generateKnowledgeBuilderDraft,
  getConversation,
  sendKnowledgeBuilderTurn,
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
 * BUILD-1..3/5 (docs/prd.md §8.9), docs/adr.md ADR-035 #5. Non-streaming,
 * same pattern as RoleplaySessionChat — a turn resolves with the full
 * reply at once (no write-ahead/reliability machinery, this is a leader
 * authoring content, not a customer-facing chat turn).
 */
export default function KnowledgeBuilderChat() {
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
      const { conversationId: newConversationId, message: assistantMessage } = await sendKnowledgeBuilderTurn(
        conversationId,
        text
      );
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
      const item = await generateKnowledgeBuilderDraft(conversationId);
      router.push(`/leader/knowledge-items/${item.id}/edit`);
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
            <h2 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">AI Knowledge Builder</h2>
            <p className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              Chat to describe what you want the team to know, then generate a draft to review.
            </p>
          </div>
        </div>
        <Button size="sm" startIcon={<Sparkles className="h-4 w-4" />} onClick={handleGenerateDraft} disabled={!conversationId || isGeneratingDraft || isSending}>
          {isGeneratingDraft ? "Generating…" : "Generate Draft"}
        </Button>
      </div>

      <div ref={scrollRef} className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
        {messages.length === 0 && (
          <div className="flex h-full items-center justify-center text-center text-sm text-gray-400 dark:text-obsidian-on-surface-variant">
            Describe a fact, procedure, or sales talking point you want your team to know.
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
            rows={1}
            placeholder="Type here…"
            className="flex-1 resize-none rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-obsidian-outline-variant dark:text-obsidian-on-surface"
          />
          <VoiceRecordButton
            disabled={isSending}
            onTranscribed={(text) => text && setInput((prev) => (prev ? `${prev} ${text}` : text))}
          />
          <Button size="sm" startIcon={<PaperPlaneIcon />} onClick={handleSend} disabled={isSending || !input.trim()}>
            Send
          </Button>
        </div>
      </div>
    </div>
  );
}
