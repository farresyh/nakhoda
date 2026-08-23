import { generateObject } from "ai";
import { z } from "zod";
import { completionModel } from "@/lib/ai/provider";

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
});

export type ReRankerResult = {
  sufficient: boolean;
  /** Indices into the chunks array that the re-ranker found relevant */
  relevant_chunk_indices: number[];
  /** Human-readable explanation of why these chunks are/aren't relevant */
  reasoning: string;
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
- reasoning = short explanation (1-2 sentences) — if sufficient, say which chunks are useful; if insufficient, say what specific information is missing`;

export async function reRankChunks(
  query: string,
  chunks: ReRankerChunk[],
  apiKey?: string,
): Promise<ReRankerResult> {
  if (chunks.length === 0) {
    return {
      sufficient: false,
      relevant_chunk_indices: [],
      reasoning: "No knowledge chunks were retrieved — the knowledge base may be empty.",
    };
  }

  const chunksText = chunks
    .map((c) => `[${c.index}] ${c.content}`)
    .join("\n\n");

  const { object } = await generateObject({
    model: completionModel(apiKey),
    schema: reRankerSchema,
    system: reRankerSystemPrompt,
    prompt: `Question: ${query}\n\nChunks:\n${chunksText}`,
    // ADR-038 follow-up #52 — no temperature was set, so this call ran on
    // the provider default and gave different sufficient/insufficient
    // verdicts on byte-identical input. temperature: 0 makes the judgment
    // deterministic for the same question + chunks.
    temperature: 0,
  });

  return object;
}
