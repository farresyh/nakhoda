import { generateObject } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { recordLlmUsage } from "@/lib/llmUsage";
import { backendFetch } from "@/lib/server/backendFetch";
import { resolveLanguageName } from "@/lib/roleplay/language";
import { DEFAULT_SALES_METHODOLOGY } from "@/lib/roleplay/methodology";

async function getOrgLanguage(request: NextRequest): Promise<string> {
  try {
    const res = await backendFetch(request, "/api/system-settings", { method: "GET" });
    if (res.ok) {
      const data = await res.json();
      const enabled = data?.enabled_languages ?? null;
      return enabled?.[0] ?? "ms";
    }
  } catch {}
  return "ms";
}

/**
 * ROLE-8/9 (docs/prd.md §11), docs/adr.md ADR-026 #4/#5. Structured output
 * (generateObject, not streamText) against the full transcript plus relevant
 * approved knowledge (to fact-check what the agent said) — fired once, right
 * after the session is ended, in one synchronous round-trip (no async job,
 * same reasoning as ADR-026 #5). score is always surfaced with an explicit
 * "training aid, not an official employee assessment" label (ROLE-9,
 * USER-6) — that label lives in the frontend component, not here.
 *
 * ADR-039 #9 — full_scenario sessions only. On-the-Spot sessions end
 * manually and have no coaching report (the transcript is the deliverable);
 * the frontend never calls this for them.
 */
// Real bug found 2026-08-08: a bare language code buried at the end of a
// long prompt was ignored by DeepSeek's structured-output path — the report
// came back in English despite session.language being "ms". Moving the
// instruction into `system` (read first, not diluted by the transcript) and
// naming the language explicitly (see language.ts) fixes this.
function coachingLanguageInstruction(languageCode: string): string {
  const name = resolveLanguageName(languageCode);
  return [
    `Write this entire coaching report in ${name}.`,
    `Every string value in your JSON output — every bullet in strengths/improvement_areas/missed_concerns, better_response_example, recommended_next_step — must be written entirely in ${name}, not English, unless ${name} literally is English.`,
    "Only the JSON field/key names themselves stay in English (that's the schema, not the content) — every value must be in the language above.",
  ].join(" ");
}

const coachingSchema = z.object({
  strengths: z.array(z.string()).describe("What the agent did well during this role-play, as short bullet points."),
  improvement_areas: z.array(z.string()).describe("Concrete areas the agent could improve, as short bullet points."),
  missed_concerns: z.array(z.string()).describe("Customer concerns or objections the agent didn't address, if any. Empty array if none."),
  better_response_example: z.string().describe("One concrete example of a better response the agent could have given at some point in the conversation."),
  recommended_next_step: z.string().describe("One concrete, actionable next step for the agent's development."),
  score: z.number().int().min(0).max(100).describe("An indicative 0-100 training score for this session."),
});

export class RoleplayCoachingError extends Error {
  constructor(
    message: string,
    public status: number
  ) {
    super(message);
  }
}

async function getEndedSession(request: NextRequest, sessionId: number) {
  const res = await backendFetch(request, `/api/roleplay-sessions/${sessionId}`);
  if (!res.ok) throw new RoleplayCoachingError("Could not load the role-play session.", res.status);
  const { roleplay_session } = await res.json();
  if (roleplay_session.status !== "ended") {
    throw new RoleplayCoachingError("This session has not been ended yet.", 422);
  }
  return roleplay_session;
}

async function fetchFactCheckChunks(request: NextRequest, transcript: string, productId: number | null): Promise<string[]> {
  try {
    const res = await backendFetch(request, "/api/retrieve", {
      method: "POST",
      body: JSON.stringify({
        query: transcript.slice(0, 2000),
        scope: productId ? "product" : "all",
        product_id: productId ?? undefined,
      }),
    });
    if (!res.ok) return [];
    const data = await res.json();
    return (data.chunks ?? []).map((c: { content: string }) => c.content);
  } catch (error) {
    console.error("[llm/roleplay-coaching] fact-check retrieval failed", error);
    return [];
  }
}

export async function generateRoleplayCoachingReport(request: NextRequest, sessionId: number) {
  const session = await getEndedSession(request, sessionId);
  const messages: Array<{ role: string; content: string }> = session.messages ?? [];

  const transcript = messages
    .map((m) => `${m.role === "agent" ? "Agent" : m.role === "coach" ? "Coach" : "Customer"}: ${m.content}`)
    .join("\n");
  const agentText = messages.filter((m) => m.role === "agent").map((m) => m.content).join(" ");

  const factCheckChunks = await fetchFactCheckChunks(request, agentText, session.product_id);

  const prompt = [
    `You are a sales coach reviewing a completed role-play training transcript. Scenario: "${session.scenario_title}" (training focus: ${session.training_type_name}, difficulty: ${session.difficulty}).`,
    "The agent is the trainee being coached; the customer turns were played by an AI simulating this situation:",
    session.situation_brief,
    // ADR-039 #4 — the embedded default methodology is the grading rubric.
    "",
    "The agent's training follows this sales methodology. Grade the transcript primarily against it — did the agent ask permission and discover the customer's situation before recommending, or jump straight to a product? Point out where they followed it and where they deviated:",
    DEFAULT_SALES_METHODOLOGY,
    "",
    "Approved knowledge available to fact-check what the agent claimed (if any):",
    factCheckChunks.length > 0 ? factCheckChunks.join("\n\n") : "(none available)",
    "",
    "Full transcript:",
    transcript,
    "",
    "Give specific, actionable coaching feedback grounded in what actually happened in this transcript — not generic sales advice.",
  ].join("\n");

  const credentials = await getLlmCredentials(request);
  const orgLanguage = await getOrgLanguage(request);
  const { object: report, usage } = await generateObject({
    model: completionModel(credentials.deepseek_api_key ?? undefined),
    schema: coachingSchema,
    system: coachingLanguageInstruction(orgLanguage),
    prompt,
  });

  // docs/adr.md ADR-069 #4 — fail-open, same reasoning as completion.ts's
  // isolated usage-logging block: must never affect the coaching report
  // that was just generated.
  try {
    await recordLlmUsage(request, {
      provider: "deepseek",
      model: "deepseek-chat",
      purpose: "coaching",
      prompt_tokens: usage.inputTokens,
      cached_tokens: usage.inputTokenDetails.cacheReadTokens,
      completion_tokens: usage.outputTokens,
    });
  } catch (error) {
    console.error("[llm/roleplay-coaching] failed to record llm usage", error);
  }

  const putRes = await backendFetch(request, `/api/roleplay-sessions/${sessionId}/coaching-report`, {
    method: "PUT",
    body: JSON.stringify({
      coaching_strengths: report.strengths,
      coaching_improvement_areas: report.improvement_areas,
      coaching_missed_concerns: report.missed_concerns,
      coaching_better_response_example: report.better_response_example,
      coaching_recommended_next_step: report.recommended_next_step,
      coaching_score: report.score,
    }),
  });

  if (!putRes.ok) {
    throw new RoleplayCoachingError("The coaching report was generated but could not be saved.", putRes.status);
  }

  return putRes.json();
}
