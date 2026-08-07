"use client";

import { useCallback, useState } from "react";
import { ChatScope, sendChatMessage, UsageStatus } from "@/lib/chat/client";
import { getConversation, submitMessageFeedback } from "@/lib/api";

export type ChatMessage = {
  id: string;
  dbId: number | null;
  role: "agent" | "assistant";
  content: string;
  status: "streaming" | "done";
  feedback: "helpful" | "not_helpful" | "incorrect" | null;
};

type ScopeInput = { scope?: ChatScope; productId?: number; categoryId?: number };

/**
 * CONV-1 (docs/prd.md §8.4) — ChatGPT-style, user-triggered "New Chat" only
 * (docs/adr.md ADR-023 #2). `id` here is a client-generated key (React keys
 * only); `dbId` is the real Laravel message id, needed for CONV-4/5/6
 * feedback calls — null until the server round-trip resolves (instant path)
 * or the response headers arrive (stream path), so feedback controls stay
 * disabled until then (see KnowledgeAssistantChat.tsx).
 */
export function useKnowledgeAssistantChat() {
  const [conversationId, setConversationId] = useState<number | null>(null);
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [isSending, setIsSending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // docs/adr.md ADR-032 #3 — set from the most recent turn's response;
  // starts "ok" so no banner flashes before the first message is sent.
  const [usageStatus, setUsageStatus] = useState<UsageStatus>("ok");

  const newChat = useCallback(() => {
    setConversationId(null);
    setMessages([]);
    setError(null);
  }, []);

  // CONV-2 "open" — resumes an existing conversation from the history list.
  const loadConversation = useCallback(async (id: number) => {
    setError(null);
    try {
      const conversation = await getConversation(id);
      setConversationId(conversation.id);
      setMessages(
        conversation.messages.map((m) => ({
          id: String(m.id),
          dbId: m.id,
          role: m.role,
          content: m.content ?? "",
          status: "done" as const,
          feedback: m.feedback?.feedback_type ?? null,
        }))
      );
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not load that conversation.");
    }
  }, []);

  const sendMessage = useCallback(
    async (text: string, scopeInput: ScopeInput = {}) => {
      const trimmed = text.trim();
      if (!trimmed || isSending) return;

      setError(null);
      const agentMessageId = crypto.randomUUID();
      const assistantMessageId = crypto.randomUUID();
      setMessages((prev) => [
        ...prev,
        { id: agentMessageId, dbId: null, role: "agent", content: trimmed, status: "done", feedback: null },
        { id: assistantMessageId, dbId: null, role: "assistant", content: "", status: "streaming", feedback: null },
      ]);
      setIsSending(true);

      try {
        const result = await sendChatMessage({ conversationId, message: trimmed, ...scopeInput }, (textSoFar) => {
          setMessages((prev) => prev.map((m) => (m.id === assistantMessageId ? { ...m, content: textSoFar } : m)));
        });
        setConversationId(result.conversationId);
        setUsageStatus(result.usageStatus);
        setMessages((prev) =>
          prev.map((m) => (m.id === assistantMessageId ? { ...m, status: "done", dbId: result.assistantMessageId } : m))
        );
      } catch (err) {
        const message = err instanceof Error ? err.message : "Something went wrong.";
        setError(message);
        setMessages((prev) =>
          prev.map((m) => (m.id === assistantMessageId ? { ...m, content: "Sorry, something went wrong. Please try again.", status: "done" } : m))
        );
      } finally {
        setIsSending(false);
      }
    },
    [conversationId, isSending]
  );

  const giveFeedback = useCallback(
    async (messageId: string, feedbackType: "helpful" | "not_helpful" | "incorrect", reason?: string) => {
      const message = messages.find((m) => m.id === messageId);
      if (!message?.dbId) return;

      // Optimistic — the leader-review-item/DASH-5 side effect for
      // 'incorrect' happens server-side regardless of whether this client
      // stays around to see the response.
      setMessages((prev) => prev.map((m) => (m.id === messageId ? { ...m, feedback: feedbackType } : m)));
      try {
        await submitMessageFeedback(message.dbId, feedbackType, reason);
      } catch {
        setMessages((prev) => prev.map((m) => (m.id === messageId ? { ...m, feedback: message.feedback } : m)));
      }
    },
    [messages]
  );

  return { conversationId, messages, isSending, error, usageStatus, sendMessage, newChat, loadConversation, giveFeedback };
}
