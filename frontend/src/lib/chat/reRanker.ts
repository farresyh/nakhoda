import { generateObject } from "ai";
import { withChatSignal } from "@/lib/chat/requestBudget";
import { z } from "zod";
import { completionModel } from "@/lib/ai/provider";
import { resolveLanguageName } from "@/lib/roleplay/language";

/**
 * ADR-038 — LLM semantic re-ranker replaces the numeric similarity threshold.
 * After /api/retrieve returns top-5 chunks, this re-ranker reads them and
 * determines which (if any) are genuinely relevant to the agent's question.
 *
 * The decision is now a semantic judgment, not a math comparison — this
 * fixes the three weaknesses of numeric thresholding:
 * 1. BM queries score lower than English (embedding model bias)
 * 2. Short queries lack semantic signal ("fwd majestic" = 0.32)
 * 3. A single static threshold can't be correct for all query types/languages
 */

const reRankerSchema = z.object({
  sufficient: z.boolean(),
  relevant_chunk_indices: z.array(z.number()),
  reasoning: z.string(),
  // docs/adr.md ADR-080 #1 — a short paraphrase of each chunk, generated in
  // this SAME call (the LLM already reads all chunks + the question here),
  // used for the agent-facing disambiguation options when sufficient=false.
  // Strictly grounded on that chunk's own content — never a new fact.
  //
  // Flat array of strings, ONE per chunk, in the SAME order as the chunks
  // were given (chunk_labels[i] describes chunks[i]) — deliberately NOT an
  // array of {index, label} objects. DeepSeek's structured-output
  // compatibility mode (it doesn't support native JSON schema, ADR-038 #3)
  // was observed collapsing that nested shape back down to plain strings,
  // failing Zod validation on a real query during ADR-080 follow-up QA. A
  // flat string array is trivial for compatibility-mode output to match.
  chunk_labels: z.array(z.string()),
});

export class InvalidReRankerResultError extends Error {
  constructor() {
    super("Invalid re-ranker result.");
    this.name = "InvalidReRankerResultError";
  }
}

export type ReRankerResult = {
  sufficient: boolean;
  /** Indices into the chunks array that the re-ranker found relevant */
  relevant_chunk_indices: number[];
  /** Human-readable explanation of why these chunks are/aren't relevant */
  reasoning: string;
  /** docs/adr.md ADR-080 #1 — chunk_labels[i] describes the chunk at chunks[i] */
  chunk_labels: string[];
};

type ReRankerChunk = {
  index: number;
  content: string;
  similarity_score: number;
};

const reRankerSystemPrompt = `You are judging whether the Approved Knowledge chunks below contain information relevant to answering the agent's question.

Be strict:
- Exclude chunks that mention the wrong product — a chunk about Medical Care+ is NOT relevant to a question about Protect Direct, even if both are insurance products.
- Exclude chunks that are only tangentially related — the chunk must actually contain the answer, not just share a keyword.
- If you're unsure whether a chunk is relevant, exclude it — better to say "insufficient" than to give a wrong answer.

For each chunk, determine if it truly helps answer the question. Return:
- sufficient = true if at least one chunk is relevant; false otherwise
- relevant_chunk_indices = array of indices (0-4) of the relevant chunks
- reasoning = short explanation (1-2 sentences) — if sufficient, say which chunks are useful; if insufficient, say what specific information is missing
- chunk_labels = a flat array of strings, exactly one per chunk given, IN THE SAME ORDER as the chunks (the string at position 0 describes chunk [0], position 1 describes chunk [1], and so on) — each a short (under 10 words) paraphrase of what THAT chunk covers, phrased relative to the agent's question — e.g. "Minimum entry age for this product", not the chunk's raw text. Strictly paraphrase that chunk's own content only — never introduce a fact the chunk doesn't contain. Produce one for every chunk regardless of whether you judged it relevant, so the agent can pick from all of them if none was a confident enough match.`;

export async function reRankChunks(
  query: string,
  chunks: ReRankerChunk[],
  apiKey?: string,
  // docs/adr.md ADR-080 follow-up — chunk_labels are agent-facing, so they
  // must follow the org's configured language (ADR-037 Slice 1) same as the
  // real answer does. `reasoning` deliberately stays whatever language the
  // model naturally produces — it's leader/internal-review-facing, not
  // constrained here, keeping this one instruction narrowly scoped.
  orgLanguage?: string,
  signal?: AbortSignal,
): Promise<ReRankerResult> {
  signal?.throwIfAborted();
  if (chunks.length === 0) {
    return {
      sufficient: false,
      relevant_chunk_indices: [],
      reasoning: "No knowledge chunks were retrieved — the knowledge base may be empty.",
      chunk_labels: [],
    };
  }

  const chunksText = chunks
    .map((c) => `[${c.index}] ${c.content}`)
    .join("\n\n");

  const system = orgLanguage
    ? `${reRankerSystemPrompt}\n\nWrite every chunk_label in ${resolveLanguageName(orgLanguage)}, regardless of what language the chunks or question are written in. Leave "reasoning" as-is, no language constraint on that field.`
    : reRankerSystemPrompt;

  const { object } = await withChatSignal(signal, () => generateObject({
    model: completionModel(apiKey),
    schema: reRankerSchema,
    system,
    prompt: `Question: ${query}\n\nChunks:\n${chunksText}`,
    // ADR-038 follow-up #52 — no temperature was set, so this call ran on
    // the provider default and gave different sufficient/insufficient
    // verdicts on byte-identical input. temperature: 0 makes the judgment
    // deterministic for the same question + chunks.
    temperature: 0,
    abortSignal: signal,
  }));

  // ADR-092: SDK schema validation checks shape, not grounding consistency.
  // Reject the whole verdict; never repair it into an insufficient result.
  if (
    object.relevant_chunk_indices.some(
      (index) => !Number.isInteger(index) || index < 0 || index >= chunks.length,
    ) ||
    new Set(object.relevant_chunk_indices).size !== object.relevant_chunk_indices.length ||
    object.sufficient !== (object.relevant_chunk_indices.length > 0) ||
    object.chunk_labels.length !== chunks.length
  ) {
    throw new InvalidReRankerResultError();
  }

  return object;
}
