/**
 * Browser-side caller for /llm/chat. Not src/lib/api.ts (that file only
 * talks to Laravel via the /api/* proxy, ADR-003) — same "the one Next.js-
 * side call in this file" carve-out api.ts's triggerIngestionSuggestion
 * already documents, just split into its own module because this one needs
 * to read a streaming body, not just check res.ok.
 */

export type ChatScope = "all" | "general" | "product";

export type SendChatMessageInput = {
  conversationId: number | null;
  message: string;
  scope?: ChatScope;
  productId?: number;
  categoryId?: number;
};

export type InstantChatResult = {
  type: "instant";
  conversationId: number;
  assistantMessageId: number;
  content: string;
  responseStatus: string;
};

export type StreamChatResult = {
  type: "stream";
  conversationId: number;
  assistantMessageId: number;
};

export async function sendChatMessage(
  input: SendChatMessageInput,
  onChunk: (textSoFar: string) => void
): Promise<InstantChatResult | StreamChatResult> {
  const res = await fetch("/llm/chat", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    credentials: "include",
    body: JSON.stringify({
      conversationId: input.conversationId,
      message: input.message,
      scope: input.scope,
      productId: input.productId,
      categoryId: input.categoryId,
    }),
  });

  const conversationId = Number(res.headers.get("X-Conversation-Id"));
  const assistantMessageId = Number(res.headers.get("X-Assistant-Message-Id"));

  if (!res.ok) {
    const data = await res.json().catch(() => ({ message: "Something went wrong." }));
    throw new Error(data.message ?? "Something went wrong.");
  }

  if (res.headers.get("X-Chat-Response-Type") === "stream") {
    const reader = res.body!.getReader();
    const decoder = new TextDecoder();
    let full = "";

    while (true) {
      const { done, value } = await reader.read();
      if (done) break;
      full += decoder.decode(value, { stream: true });
      onChunk(full);
    }

    return { type: "stream", conversationId, assistantMessageId };
  }

  const data = await res.json();
  onChunk(data.message.content);
  return {
    type: "instant",
    conversationId,
    assistantMessageId,
    content: data.message.content,
    responseStatus: data.message.response_status,
  };
}
