import { generateObject } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { COMPLETION_MODEL_ID, completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { createRouteAbortSignal, DEFAULT_LONG_LLM_TIMEOUT_MS } from "@/lib/ai/routeError";
import { recordAiSdkUsageSafe } from "@/lib/ai/usageReporter";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * Tier 2 of document ingestion (docs/adr.md ADR-022 #1/#5 & ADR-090).
 * Takes text Laravel has ALREADY extracted (Tier 1, zero-token or OCR fallback)
 * and enriches the draft. Supports multi-topic splitting (1 to 4 items),
 * quotation PII sanitization, and markdown financial table formatting.
 */
const knowledgeDraftItemSchema = z.object({
  title: z.string().describe("A short, specific title for this knowledge topic/item."),
  content: z
    .string()
    .describe(
      "The cleaned-up, well-organized markdown content for this topic. Convert all calculation schedules, wakalah charges, tabarru rates, and cash value matrices into clean Markdown tables."
    ),
  category_name: z
    .string()
    .nullable()
    .describe("Best-guess category name from the organization's existing categories, or null if none fit."),
  product_name: z
    .string()
    .nullable()
    .describe("Best-guess product name from the organization's existing products, or null if none fit."),
  language: z.enum(["en", "ms"]),
  is_official_fact: z.boolean(),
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

const multiItemSuggestionSchema = z.object({
  items: z
    .array(knowledgeDraftItemSchema)
    .min(1)
    .max(4)
    .describe(
      "1 to 4 distinct knowledge items. If the document covers multiple distinct topics (e.g. Core Benefits, Policy Exclusions & Terms, Investment Fund Fact Sheets), split them into 2 to 4 focused items. If the document is short and focused on a single topic, return 1 item."
    ),
});

type NamedOption = { id: number; name: string; organization_id: number };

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

  const [categoriesRes, productsRes, meRes] = await Promise.all([
    backendFetch(request, "/api/leader/knowledge-categories"),
    backendFetch(request, "/api/leader/products"),
    backendFetch(request, "/api/me"),
  ]);
  // Same rule as the knowledge builder: without these the suggestion silently
  // loses its category and product instead of failing.
  if (!categoriesRes.ok || !productsRes.ok || !meRes.ok) {
    throw new IngestionSuggestionError("Could not load your categories and products. Try again.", 502);
  }
  const { knowledge_categories: allCategories }: { knowledge_categories: NamedOption[] } = await categoriesRes.json();
  const { products: allProducts }: { products: NamedOption[] } = await productsRes.json();
  const me: { user?: { organization_id: number } } = await meRes.json();
  const ownOrganizationId = me.user?.organization_id ?? null;

  // docs/adr.md ADR-030 — only offer this org's own options to suggest from.
  const categories = allCategories.filter((c) => c.organization_id === ownOrganizationId);
  const products = allProducts.filter((p) => p.organization_id === ownOrganizationId);

  const credentials = await getLlmCredentials(request, "leader", ["deepseek"]);
  const { object: suggestion, usage } = await generateObject({
    model: completionModel(credentials.deepseek),
    abortSignal: createRouteAbortSignal(request.signal, DEFAULT_LONG_LLM_TIMEOUT_MS),
    schema: multiItemSuggestionSchema,
    maxOutputTokens: 16000,
    prompt: [
      "You are helping an agency leader turn an uploaded document into structured, high-quality knowledge base entries for sales and service agents.",
      "Rules you must strictly follow:",
      "1. MULTI-TOPIC SPLITTING (ADR-090): If the document covers multiple distinct topics (e.g. Core Benefits vs Terms/Exclusions vs Investment Funds), split them into 2 to 4 focused knowledge items. If the document is short or covers a single topic, return 1 item.",
      "2. QUOTATION & PII SANITIZATION (Zero-PII): Strictly detect and remove any individual prospect names (e.g. 'Mohd Fauzi'), IC numbers, quotation numbers, or person-specific dates. Do NOT treat an individual's quoted contribution (e.g. RM 5,540/year) as the fixed plan premium; convert it to an illustrative example note ('Contoh sebutharga ilustrasi: RM 5,540/tahun...') and extract the general minimum contribution rules instead.",
      "3. FINANCIAL TABLES: Convert all calculation schedules, wakalah charges, tabarru rates, fund allocation percentages, and cash value matrices into clean, well-formatted Markdown tables (| Year | Age | Contribution |).",
      "4. CATEGORY & PRODUCT: Only pick from the provided lists if one truly fits, otherwise return null.",
      `Existing categories in this organization: ${categories.map((c) => c.name).join(", ") || "(none yet)"}.`,
      `Existing products in this organization: ${products.map((p) => p.name).join(", ") || "(none yet)"}.`,
      "--- Extracted Document Text ---",
      sourceDocument.extracted_text,
    ].join("\n"),
  });

  await recordAiSdkUsageSafe(
    request,
    { provider: "deepseek", model: COMPLETION_MODEL_ID, purpose: "knowledge_builder" },
    usage,
    "llm/ingestion-suggest",
  );

  const items = suggestion.items ?? [];
  const firstItem = items[0];
  if (!firstItem) {
    throw new IngestionSuggestionError("No knowledge items were generated.", 502);
  }

  // Item #0 enriches the initial draft created by Tier 1
  const enrichRes = await backendFetch(request, `/api/leader/knowledge-items/${knowledgeItemId}`, {
    method: "PUT",
    body: JSON.stringify({
      title: firstItem.title,
      category_id: resolveByName(firstItem.category_name, categories),
      product_id: resolveByName(firstItem.product_name, products),
      approved_content: firstItem.content,
      language: firstItem.language,
      is_official_fact: firstItem.is_official_fact,
      tags: firstItem.tags,
      question_variations: firstItem.question_variations,
      customer_response_example: firstItem.customer_response_example,
    }),
  });

  if (!enrichRes.ok) {
    throw new IngestionSuggestionError("The AI suggestion was generated but could not be saved.", enrichRes.status);
  }

  // Items #1..#N (if any) are created as additional sibling drafts sharing source_document_id
  let failedSiblings = 0;
  for (let i = 1; i < items.length; i++) {
    const item = items[i];
    const siblingRes = await backendFetch(request, "/api/leader/knowledge-items", {
      method: "POST",
      body: JSON.stringify({
        title: item.title,
        category_id: resolveByName(item.category_name, categories),
        product_id: resolveByName(item.product_name, products),
        approved_content: item.content,
        language: item.language,
        is_official_fact: item.is_official_fact,
        tags: item.tags,
        question_variations: item.question_variations,
        customer_response_example: item.customer_response_example,
        creation_method: "document_upload",
        source_document_id: sourceDocumentId,
      }),
    });
    if (!siblingRes.ok) {
      failedSiblings += 1;
      console.error(`[llm/ingestion-suggest] failed to save sibling draft #${i} (${siblingRes.status})`);
    }
  }

  if (failedSiblings > 0) {
    throw new IngestionSuggestionError(
      `Primary draft was saved, but ${failedSiblings} additional topic draft(s) could not be saved.`,
      502,
    );
  }

  return enrichRes.json();
}
