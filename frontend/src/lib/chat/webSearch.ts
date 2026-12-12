import { generateText } from "ai";
import { completionModel, WEB_SEARCH_MODEL_ID } from "@/lib/ai/provider";
import { type AiSdkTokenUsage } from "@/lib/ai/usageReporter";
import { preparePublicSearchText, type PublicSearchText } from "@/lib/chat/webSearchPrivacy";
import { logChatError } from "@/lib/chat/diagnostics";
import { withChatSignal } from "@/lib/chat/requestBudget";

declare const preparedWebSearchQuery: unique symbol;
type PreparedWebSearchQuery = PublicSearchText & { readonly [preparedWebSearchQuery]: true };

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
 * ADR-087: only a standalone question that passed the local privacy check
 * goes to the query optimizer. It never receives conversation history. An
 * unavailable optimizer or unusable result must not trigger a web search.
 */
export async function sanitizeSearchQuery(
  query: PublicSearchText,
  apiKey?: string,
  signal?: AbortSignal,
  onUsage?: (usage: AiSdkTokenUsage) => void | Promise<void>,
): Promise<PreparedWebSearchQuery | null> {
  signal?.throwIfAborted();
  const candidate = preparePublicSearchText(query);
  if (!candidate) return null;
  const systemPrompt = [
    "Rewrite a Malaysian insurance agent's general question into a short public web search query in Malay or English.",
    "Omit all names, contact details, customer-specific information and private identifiers.",
    "If the question needs private context or you cannot make a useful public query, output exactly NO_SAFE_QUERY.",
    "Otherwise output only the standalone search query on one line.",
  ].join("\n");

  try {
    const result = await withChatSignal(signal, () => generateText({
      model: completionModel(apiKey),
      abortSignal: signal,
      system: systemPrompt,
      prompt: candidate,
      temperature: 0,
    }));
    if (result.usage && onUsage) await onUsage(result.usage);
    const resultQuery = preparePublicSearchText(result.text.trim().replace(/^["']|["']$/g, ""));
    return resultQuery === null ? null : resultQuery as PreparedWebSearchQuery;
  } catch (error) {
    signal?.throwIfAborted();
    logChatError("web_search", error);
    return null;
  }
}

/**
 * docs/adr.md ADR-087 #2 — Calls OpenAI Responses API with gpt-4o-mini and
 * web_search_preview tool to search the internet and return an accurate,
 * cited answer.
 */
export async function performOpenAiWebSearch(
  sanitizedQuery: PreparedWebSearchQuery,
  orgLanguage: string = "ms",
  openaiApiKey?: string,
  signal?: AbortSignal
): Promise<WebSearchResult> {
  signal?.throwIfAborted();
  const query = preparePublicSearchText(sanitizedQuery);
  if (!query) throw new Error("Web search requires a safe public query.");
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
          content: query,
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
    sanitizedQuery: query,
    citations,
    usage: {
      promptTokens: data.usage?.input_tokens ?? 0,
      completionTokens: data.usage?.output_tokens ?? 0,
      totalTokens: data.usage?.total_tokens ?? 0,
    },
  };
}

