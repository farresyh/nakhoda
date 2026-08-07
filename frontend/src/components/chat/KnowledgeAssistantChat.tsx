"use client";

import React, { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import Button from "@/components/ui/button/Button";
import Select from "@/components/form/Select";
import { AlertIcon, ChatIcon, CopyIcon, ListIcon, PaperPlaneIcon } from "@/icons/index";
import { ThumbsDown, ThumbsUp } from "lucide-react";
import { ChatMessage, useKnowledgeAssistantChat } from "@/hooks/useKnowledgeAssistantChat";
import { getComplianceReminder, listProducts, Product } from "@/lib/api";
import { ChatScope } from "@/lib/chat/client";

const FOLLOW_UP_SUGGESTIONS = ["Can you give an example?", "What if the customer pushes back on this?", "Explain that more simply."];

// CHAT-14 — shown whenever the organization hasn't customized its own
// reminder text (no Settings UI to do so until Phase 8, docs/adr.md
// ADR-023 #11). Deliberately generic, not insurance-specific, since this
// codebase stays vertical-agnostic (ADR-008).
const DEFAULT_COMPLIANCE_REMINDER =
  "Reminder: only share customer information as permitted by your organization's policy, and verify sensitive details independently before acting on them.";

function ScopeSelector({
  products,
  scope,
  productId,
  onChange,
}: {
  products: Product[];
  scope: ChatScope;
  productId: number | null;
  onChange: (scope: ChatScope, productId: number | null) => void;
}) {
  // CHAT-4 — occupies the same slot the TailAdmin /text-generator demo uses
  // for its "model selector" (ADR-011 #1); an agent picks a knowledge scope
  // here, never an LLM model.
  const options = [
    { value: "all", label: "All Knowledge" },
    { value: "general", label: "General (not product-specific)" },
    ...products.map((p) => ({ value: `product:${p.id}`, label: p.name })),
  ];

  return (
    <Select
      options={options}
      placeholder="Knowledge scope"
      defaultValue={scope === "product" && productId ? `product:${productId}` : scope}
      onChange={(value) => {
        if (value.startsWith("product:")) {
          onChange("product", Number(value.slice("product:".length)));
        } else {
          onChange(value as ChatScope, null);
        }
      }}
      className="!h-10 !w-64"
    />
  );
}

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
          className="h-8 w-64 rounded-md border border-gray-300 bg-transparent px-2 text-xs text-gray-800 focus:border-brand-300 focus:outline-hidden dark:border-gray-700 dark:text-white/90"
        />
        <button
          onClick={() => {
            onFeedback("incorrect", reason || undefined);
            setShowReasonInput(false);
          }}
          className="text-xs font-medium text-brand-500 hover:underline"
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
  const [scope, setScope] = useState<ChatScope>("all");
  const [productId, setProductId] = useState<number | null>(null);
  const [products, setProducts] = useState<Product[]>([]);
  const [copiedId, setCopiedId] = useState<string | null>(null);
  const [complianceReminder, setComplianceReminder] = useState(DEFAULT_COMPLIANCE_REMINDER);
  const scrollRef = useRef<HTMLDivElement>(null);
  const searchParams = useSearchParams();

  useEffect(() => {
    listProducts()
      .then(setProducts)
      .catch(() => setProducts([]));
  }, []);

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
    void sendMessage(text, { scope, productId: productId ?? undefined });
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
    <div className="flex h-[calc(100vh-180px)] flex-col rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
      <div className="flex flex-col gap-3 border-b border-gray-200 px-5 py-4 dark:border-gray-800 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-center gap-2">
          <ChatIcon className="h-5 w-5 shrink-0 text-brand-500" />
          <h2 className="text-lg font-semibold whitespace-nowrap text-gray-800 dark:text-white/90">Knowledge Assistant</h2>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <ScopeSelector products={products} scope={scope} productId={productId} onChange={(s, p) => { setScope(s); setProductId(p); }} />
          <Link
            href="/chat/history"
            className="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-medium whitespace-nowrap text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:text-gray-400 dark:ring-gray-700 dark:hover:bg-white/[0.03]"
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
          <div className="flex h-full items-center justify-center text-center text-sm text-gray-400 dark:text-gray-500">
            Ask me anything about your products, policies, or how to handle a customer scenario.
          </div>
        )}
        {messages.map((message) => (
          <div key={message.id} className={`flex ${message.role === "agent" ? "justify-end" : "justify-start"}`}>
            <div
              className={`group relative max-w-[75%] rounded-2xl px-4 py-2.5 text-sm ${
                message.role === "agent"
                  ? "bg-brand-500 text-white"
                  : "bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-white/90"
              }`}
            >
              {message.role === "assistant" && message.status === "streaming" && message.content === "" ? (
                <TypingIndicator />
              ) : (
                <p className="whitespace-pre-wrap">{message.content}</p>
              )}
              {message.role === "assistant" && message.status === "done" && message.content && (
                <div className="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-gray-400">
                  <button
                    onClick={() => handleCopy(message.id, message.content)}
                    aria-label="Copy answer to clipboard"
                    className="flex items-center gap-1 transition hover:text-gray-600 dark:hover:text-gray-300"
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
                className="rounded-full border border-gray-200 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/[0.03]"
              >
                {suggestion}
              </button>
            ))}
          </div>
        )}

        {error && <p className="text-sm text-error-500">{error}</p>}
      </div>

      <div className="border-t border-gray-200 p-4 dark:border-gray-800">
        <div className="flex items-end gap-3">
          <textarea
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
            className="w-full resize-none rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 shadow-theme-xs placeholder:text-gray-400 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/10 disabled:opacity-50 dark:border-gray-700 dark:text-white/90 dark:placeholder:text-white/30 dark:focus:border-brand-800"
          />
          <Button size="md" onClick={() => handleSend(input)} disabled={isSending || !input.trim()} startIcon={<PaperPlaneIcon className="h-4 w-4" />}>
            Send
          </Button>
        </div>
        {/* CHAT-14 — org-configurable (docs/adr.md ADR-023 #11), falls back
            to a platform-default string when not customized. */}
        <p className="mt-2 text-xs text-gray-400 dark:text-gray-500">{complianceReminder}</p>
      </div>
    </div>
  );
}
