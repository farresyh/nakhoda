"use client";

import { useCallback, useState } from "react";
import { ChatStreamError, DisambiguationOption, sendChatMessage, UsageStatus } from "@/lib/chat/client";
import { insufficientKnowledgeReply } from "@/lib/chat/fixedReplies";
import { getConversation, submitMessageFeedback } from "@/lib/api";

export type ChatMessage = {
  id: string;
  dbId: number | null;
  role: "agent" | "assistant";
  content: string;
  status: "streaming" | "done";
  feedback: "helpful" | "not_helpful" | "incorrect" | null;
  // docs/adr.md ADR-080 #2 — only meaningful for role='assistant'.
  responseStatus: string | null;
  warning?: string;
  disambiguationOptions: DisambiguationOption[] | null;
  // docs/adr.md ADR-087 #1 — citations for web search response.
  webSearchSources: { title: string; url: string }[] | null;
};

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
          responseStatus: m.response_status,
          warning: m.response_status === "sync_failed" || m.response_status === "in_progress"
            ? "Reply completion was not confirmed. Review before trying again." : undefined,
          disambiguationOptions: m.disambiguation_options,
          webSearchSources: m.web_search_sources ?? null,
        }))
      );
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not load that conversation.");
    }
  }, []);

  const sendMessage = useCallback(
    async (
      text: string,
      options?: {
        disambiguation?: { selectedChunk: Omit<DisambiguationOption, "label">; disambiguationMessageId: number };
        webSearch?: { originalMessageId: number };
      }
    ) => {
      const trimmed = text.trim();
      if (!trimmed || isSending) return;

      setError(null);
      const agentMessageId = crypto.randomUUID();
      const assistantMessageId = crypto.randomUUID();
      setMessages((prev) => [
        ...prev,
        { id: agentMessageId, dbId: null, role: "agent", content: trimmed, status: "done", feedback: null, responseStatus: null, disambiguationOptions: null, webSearchSources: null },
        { id: assistantMessageId, dbId: null, role: "assistant", content: "", status: "streaming", feedback: null, responseStatus: null, disambiguationOptions: null, webSearchSources: null },
      ]);
      setIsSending(true);

      try {
        const result = await sendChatMessage(
          {
            conversationId,
            message: trimmed,
            selectedChunk: options?.disambiguation?.selectedChunk,
            disambiguationMessageId: options?.disambiguation?.disambiguationMessageId,
            webSearch: options?.webSearch,
          },
          (textSoFar) => {
            setMessages((prev) => prev.map((m) => (m.id === assistantMessageId ? { ...m, content: textSoFar } : m)));
          }
        );
        setConversationId(result.conversationId);
        setUsageStatus(result.usageStatus);
        setMessages((prev) =>
          prev.map((m) =>
            m.id === assistantMessageId
              ? {
                  ...m,
                  status: "done",
                  dbId: result.assistantMessageId,
                  responseStatus: result.responseStatus,
                  warning: result.type === "stream" && result.responseStatus === "sync_failed"
                    ? result.failureCode === "persistence_failed"
                      ? "The reply could not be confirmed as saved. Review before trying again."
                      : "This reply is incomplete. Do not rely on it as a completed answer."
                    : undefined,
                  disambiguationOptions: result.type === "instant" ? result.disambiguationOptions : null,
                  webSearchSources: result.type === "instant" ? result.webSearchSources ?? null : null,
                }
              : m
          )
        );
      } catch (err) {
        const message = err instanceof Error ? err.message : "Something went wrong.";
        setError(message);
        if (err instanceof ChatStreamError && err.context) {
          setConversationId(err.context.conversationId);
          setUsageStatus(err.context.usageStatus);
        }
        setMessages((prev) =>
          prev.map((m) => (m.id === assistantMessageId ? {
            ...m, content: m.content || "The reply could not be completed.", status: "done", responseStatus: "sync_failed",
            warning: "This reply is incomplete. Review before trying again.",
          } : m))
        );
      } finally {
        setIsSending(false);
      }
    },
    [conversationId, isSending]
  );

  const sendWebSearch = useCallback(
    (questionText: string, originalMessageId: number) => {
      void sendMessage(questionText, { webSearch: { originalMessageId } });
    },
    [sendMessage]
  );

  // docs/adr.md ADR-080 #5 — "none of these" is client-side only. The
  // unanswered_questions record already exists (created unconditionally
  // when the disambiguation message was first produced), so there's nothing
  // to call server-side — just swap the displayed content to the standard
  // insufficient fallback and clear the options so the buttons disappear.
  const dismissDisambiguation = useCallback((messageId: string, orgLanguage: string) => {
    setMessages((prev) =>
      prev.map((m) => (m.id === messageId ? { ...m, content: insufficientKnowledgeReply(orgLanguage), disambiguationOptions: null, responseStatus: "insufficient" } : m))
    );
  }, []);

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

  return {
    conversationId,
    messages,
    isSending,
    error,
    usageStatus,
    sendMessage,
    sendWebSearch,
    newChat,
    loadConversation,
    giveFeedback,
    dismissDisambiguation,
  };
}
