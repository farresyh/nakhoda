import { generateObject } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * Tier 2 of document ingestion (docs/adr.md ADR-022 #1/#5) — the only place
 * in Phase 3 that calls an LLM. Takes text Laravel has ALREADY extracted
 * (Tier 1, zero-token, docs/adr.md ADR-022 #1), never the original file, and
 * enriches the raw-text draft Laravel already created via the existing
 * PUT /leader/knowledge-items/{id} endpoint (ADR-021) — it never creates a
 * new knowledge item itself (ADR-022 #3: one document = one draft).
 */
const suggestionSchema = z.object({
  title: z.string().describe("A short, specific title for this knowledge item."),
  content: z
    .string()
    .describe("The cleaned-up, well-organized version of the source text — this becomes the knowledge item's body."),
  category_name: z
    .string()
    .nullable()
    .describe("Best-guess category name from the organization's existing categories, or null if none fit."),
  product_name: z
    .string()
    .nullable()
    .describe("Best-guess product name from the organization's existing products, or null if none fit."),
  language: z.enum(["en", "bm", "mixed"]),
  content_type: z.enum(["product_fact", "sales_guidance", "general"]),
  tags: z.array(z.string()),
  question_variations: z
    .string()
    .nullable()
    .describe("A few example questions an agent might ask that this content answers, one per line."),
  customer_response_example: z
    .string()
    .nullable()
    .describe("An example of how an agent could phrase this to a customer, in their own words."),
});

type NamedOption = { id: number; name: string };

function resolveByName(name: string | null, options: NamedOption[]): number | null {
  if (!name) return null;
  const match = options.find((option) => option.name.trim().toLowerCase() === name.trim().toLowerCase());
  return match?.id ?? null;
}

export class IngestionSuggestionError extends Error {
  constructor(
    message: string,
    public status: number
  ) {
    super(message);
  }
}

export async function suggestAndEnrichDraft(request: NextRequest, sourceDocumentId: number) {
  const documentRes = await backendFetch(request, `/api/leader/source-documents/${sourceDocumentId}`);
  if (!documentRes.ok) {
    throw new IngestionSuggestionError("Could not load the source document.", documentRes.status);
  }
  const { source_document: sourceDocument } = await documentRes.json();

  if (sourceDocument.status !== "extracted" || !sourceDocument.extracted_text) {
    throw new IngestionSuggestionError("This document has no extracted text ready to suggest from yet.", 422);
  }
  const knowledgeItemId = sourceDocument.knowledge_item?.id;
  if (!knowledgeItemId) {
    throw new IngestionSuggestionError("This document has no draft knowledge item to enrich.", 422);
  }

  const [categoriesRes, productsRes] = await Promise.all([
    backendFetch(request, "/api/leader/knowledge-categories"),
    backendFetch(request, "/api/leader/products"),
  ]);
  const { knowledge_categories: categories }: { knowledge_categories: NamedOption[] } = categoriesRes.ok
    ? await categoriesRes.json()
    : { knowledge_categories: [] };
  const { products }: { products: NamedOption[] } = productsRes.ok ? await productsRes.json() : { products: [] };

  const credentials = await getLlmCredentials(request);
  const { object: suggestion } = await generateObject({
    model: completionModel(credentials.deepseek_api_key ?? undefined),
    schema: suggestionSchema,
    prompt: [
      "You are helping a leader turn an uploaded document into a knowledge base entry for their team of sales/service agents.",
      "Read the extracted document text below and suggest structured fields for it.",
      `Existing categories in this organization: ${categories.map((c) => c.name).join(", ") || "(none yet)"}.`,
      `Existing products in this organization: ${products.map((p) => p.name).join(", ") || "(none yet)"}.`,
      "Only pick a category_name/product_name from those exact lists if one truly fits — otherwise return null, don't invent a new one.",
      "---",
      sourceDocument.extracted_text,
    ].join("\n"),
  });

  const enrichRes = await backendFetch(request, `/api/leader/knowledge-items/${knowledgeItemId}`, {
    method: "PUT",
    body: JSON.stringify({
      title: suggestion.title,
      category_id: resolveByName(suggestion.category_name, categories),
      product_id: resolveByName(suggestion.product_name, products),
      approved_content: suggestion.content,
      language: suggestion.language,
      content_type: suggestion.content_type,
      tags: suggestion.tags,
      question_variations: suggestion.question_variations,
      customer_response_example: suggestion.customer_response_example,
    }),
  });

  if (!enrichRes.ok) {
    throw new IngestionSuggestionError("The AI suggestion was generated but could not be saved.", enrichRes.status);
  }

  return enrichRes.json();
}
