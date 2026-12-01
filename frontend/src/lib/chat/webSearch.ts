import { generateText } from "ai";
import { completionModel, WEB_SEARCH_MODEL_ID } from "@/lib/ai/provider";
import { type AiSdkTokenUsage } from "@/lib/ai/usageReporter";
import { HistoryPair } from "@/lib/chat/memory";
import { logChatError } from "@/lib/chat/diagnostics";
import { withChatSignal } from "@/lib/chat/requestBudget";

export type WebSearchCitation = {
  title: string;
  url: string;
};

export type WebSearchResult = {
  text: string;
  sanitizedQuery: string;
  citations: WebSearchCitation[];
  usage?: {
    promptTokens: number;
    completionTokens: number;
    totalTokens: number;
  };
};

/**
 * docs/adr.md ADR-087 #3 — Strips PII (names, IC, phone numbers, confidential
 * client details) and condenses multi-turn context into a clean, standalone
 * search query before sending to OpenAI Web Search. Fails open to the raw
 * question on any error.
 */
export async function sanitizeSearchQuery(
  rawQuery: string,
  history: HistoryPair[],
  apiKey?: string,
  signal?: AbortSignal,
  onUsage?: (usage: AiSdkTokenUsage) => void | Promise<void>,
): Promise<string> {
  signal?.throwIfAborted();
  const trimmed = rawQuery.trim();
  if (!trimmed) return "";

  const systemPrompt = [
    "You are a search query optimizer for Nakhoda (a Malaysian agent knowledge assistant).",
    "Your job is to convert the user's question into a clean, concise, standalone web search query.",
    "STRICT PRIVACY RULES:",
    "1. Remove ALL Personally Identifiable Information (PII) such as customer names (e.g. 'Ali', 'Puan Siti'), IC numbers, phone numbers, policy numbers, or specific client details.",
    "2. Generalize scenario details into standard search topics (e.g. 'Pelepasan cukai gaya hidup LHDN 2026', 'Syarat kelayakan Skim Rumah Pertamaku', 'Kadar OPR Bank Negara Malaysia terkini').",
    "3. Output ONLY the standalone search query text in Bahasa Melayu or English. Do not add quotes, explanations, or prefixes.",
  ].join("\n");

  const historyContext =
    history.length > 0
      ? history.map((h, i) => `Turn ${i + 1} Question: ${h.question}\nTurn ${i + 1} Answer: ${h.answer}`).join("\n\n")
      : "";

  const userPrompt = historyContext
    ? `Conversation context:\n${historyContext}\n\nCurrent Question: ${trimmed}\n\nSanitized Search Query:`
    : `Current Question: ${trimmed}\n\nSanitized Search Query:`;

  try {
    const res = await withChatSignal(signal, () => generateText({
      model: completionModel(apiKey),
      abortSignal: signal,
      system: systemPrompt,
      prompt: userPrompt,
      temperature: 0,
    }));
    if (res.usage && onUsage) {
      await onUsage(res.usage);
    }
    const sanitized = res.text.trim().replace(/^["']|["']$/g, "");
    return sanitized || trimmed;
  } catch (error) {
    signal?.throwIfAborted();
    logChatError("web_search", error);
    return trimmed;
  }
}

/**
 * docs/adr.md ADR-087 #2 — Calls OpenAI Responses API with gpt-4o-mini and
 * web_search_preview tool to search the internet and return an accurate,
 * cited answer.
 */
export async function performOpenAiWebSearch(
  sanitizedQuery: string,
  orgLanguage: string = "ms",
  openaiApiKey?: string,
  signal?: AbortSignal
): Promise<WebSearchResult> {
  signal?.throwIfAborted();
  const apiKey = openaiApiKey || process.env.OPENAI_ROLEPLAY_API_KEY || process.env.OPENAI_API_KEY;
  if (!apiKey) {
    throw new Error("OpenAI API key is not configured for Web Search.");
  }

  const languageName = orgLanguage === "ms" ? "Bahasa Melayu" : "English";

  const systemInstruction = [
    `You are Nakhoda's Knowledge Assistant providing factual information retrieved via Web Search.`,
    `Rules:`,
    `- Answer accurately, concisely, and professionally in ${languageName}.`,
    `- Base your answer strictly on the web search results. If the search results do not contain enough facts, state clearly what is known and what cannot be verified.`,
    `- Never guarantee any legal or financial claim outcome.`,
  ].join("\n");

  const res = await withChatSignal(signal, () => fetch("https://api.openai.com/v1/responses", {
    method: "POST",
    signal,
    headers: {
      Authorization: `Bearer ${apiKey}`,
      "Content-Type": "application/json",
    },
    body: JSON.stringify({
      model: WEB_SEARCH_MODEL_ID ?? "gpt-4o-mini",
      input: [
        {
          role: "system",
          content: systemInstruction,
        },
        {
          role: "user",
          content: sanitizedQuery,
        },
      ],
      tools: [{ type: "web_search_preview" }],
    }),
  }));

  if (!res.ok) {
    const errorBody = await withChatSignal(signal, () => res.text());
    throw new Error(`OpenAI Responses API error (${res.status}): ${errorBody}`);
  }

  const data = await withChatSignal(signal, () => res.json());

  const messageOutput = data.output?.find((o: { type: string }) => o.type === "message");
  const contentObj = messageOutput?.content?.[0];
  const text: string = contentObj?.text || "";

  const rawAnnotations: Array<{ type: string; title?: string; url?: string }> = contentObj?.annotations || [];
  const citations: WebSearchCitation[] = [];
  const seenUrls = new Set<string>();

  for (const ann of rawAnnotations) {
    if (ann.type === "url_citation" && ann.url && !seenUrls.has(ann.url)) {
      seenUrls.add(ann.url);
      citations.push({
        title: ann.title || new URL(ann.url).hostname.replace(/^www\./, ""),
        url: ann.url,
      });
    }
  }

  return {
    text,
    sanitizedQuery,
    citations,
    usage: {
      promptTokens: data.usage?.input_tokens ?? 0,
      completionTokens: data.usage?.output_tokens ?? 0,
      totalTokens: data.usage?.total_tokens ?? 0,
    },
  };
}

