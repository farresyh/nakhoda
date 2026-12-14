import { generateObject } from "ai";
import { z } from "zod";
import { COMPLETION_MODEL_ID, completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { createRouteAbortSignal } from "@/lib/ai/routeError";
import { recordAiSdkUsageSafe } from "@/lib/ai/usageReporter";
import { NextRequest } from "next/server";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * POST /llm/category-suggest (docs/adr.md ADR-036 #4)
 * Suggests a knowledge category for a leader-authored knowledge item
 * based on its title and content, by resolving the AI's suggestion
 * against the organization's existing categories.
 */
const categorySuggestionSchema = z.object({
  category_name: z.string().nullable().describe("The most relevant category name from the list, or null if none fit."),
});

export async function handleCategorySuggest(
  request: NextRequest,
  body: { title: string; approved_content: string }
): Promise<Response> {
  if (!body.title?.trim() || !body.approved_content?.trim()) {
    return Response.json({ message: "title and approved_content are required." }, { status: 422 });
  }

  const credentials = await getLlmCredentials(request, "leader", ["deepseek"]);

  // Fetch the org's categories — reuses the existing agent+leader-accessible
  // endpoint (same as the form's client-side call), but server-side so we
  // can resolve the AI's name suggestion to an id before returning.
  const categoriesRes = await backendFetch(request, "/api/leader/knowledge-categories", { method: "GET" });
  if (!categoriesRes.ok) {
    return Response.json({ message: "Could not fetch categories." }, { status: 502 });
  }
  const categories: { id: number; name: string }[] = await categoriesRes.json();

  try {
    const { object, usage } = await generateObject({
      model: completionModel(credentials.deepseek),
      abortSignal: createRouteAbortSignal(request.signal),
      schema: categorySuggestionSchema,
      system: "Suggest which knowledge category the following title and content best belong to. Only pick from the provided list of category names. If none fit, return null.",
      prompt: [
        "Available categories:",
        ...categories.map((c) => `- ${c.name}`),
        "",
        `Title: ${body.title.trim()}`,
        `Content: ${body.approved_content.trim().slice(0, 2000)}`,
      ].join("\n"),
    });

    await recordAiSdkUsageSafe(
      request,
      { provider: "deepseek", model: COMPLETION_MODEL_ID, purpose: "knowledge_builder" },
      usage,
      "llm/category-suggest",
    );

    if (object.category_name) {
      const match = categories.find(
        (c) => c.name.toLowerCase().trim() === object.category_name!.toLowerCase().trim()
      );
      if (match) {
        return Response.json({ category_id: match.id, category_name: match.name });
      }
    }

    return Response.json({ category_id: null, category_name: null });
  } catch (error) {
    console.error("[llm/category-suggest] failed", error);
    return Response.json({ message: "Could not generate a category suggestion." }, { status: 502 });
  }
}
