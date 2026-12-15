import { generateObject } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { COMPLETION_MODEL_ID, completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { createRouteAbortSignal } from "@/lib/ai/routeError";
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
  strengths: z
    .array(z.string())
    .describe(
      "What the agent did well during this role-play, as bullet points. Reference specific moments or phrases where they followed consultative selling principles."
    ),
  improvement_areas: z
    .array(z.string())
    .describe(
      "Concrete areas the agent must improve, as bullet points. MUST cite the agent's actual words or specific conversational turns (e.g. pointing out where they used fear tactics, guilt, rushed to a product, or skipped budget discovery) and explain why it was counterproductive."
    ),
  missed_concerns: z
    .array(z.string())
    .describe(
      "Customer concerns, life circumstances, or hesitations that the agent ignored, rushed past, or failed to explore (e.g. children's schooling, reliance on government GL, or spouse's financial role). Empty array if none."
    ),
  better_response_example: z
    .string()
    .describe(
      "One concrete, word-for-word spoken Malaysian script (in natural conversational Bahasa Melayu / rojak, NOT formal textbook translation) that the agent could literally say to this customer to handle the hesitation consultatively without pressure."
    ),
  recommended_next_step: z
    .string()
    .describe("One concrete, actionable development step for the agent to practice before their next real prospect meeting."),
  score: z
    .number()
    .int()
    .min(0)
    .max(100)
    .describe(
      "An indicative 0-100 training score calibrated strictly against the sales methodology. If the agent pushed fear tactics, guilt-tripping, or demanded closing/IC prematurely before solving the budget/need gap, score realistically (e.g. 50-65) to reflect that pushy selling damages trust."
    ),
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
        allow_instant_faq: false,
        scope: productId ? "product" : "all",
        product_id: productId ?? undefined,
      }),
    });
    if (!res.ok) return [];
    const data = await res.json();
    return ((data.chunks ?? []) as Array<{ content: string; chunk_source_field: string }>)
      .filter((chunk) => chunk.chunk_source_field === "approved_content")
      .map((chunk) => chunk.content);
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

  const credentials = await getLlmCredentials(request, "member", ["deepseek", "openai"]);
  const factCheckChunks = await fetchFactCheckChunks(request, agentText, session.product_id);

  const prompt = [
    `You are an experienced, sharp, and empathetic Malaysian Takaful Agency Leader Coach reviewing a completed sales role-play training transcript.`,
    `Scenario: "${session.scenario_title}" (Training Focus: ${session.training_type_name}, Difficulty: ${session.difficulty}).`,
    "Customer Background & Context:",
    session.situation_brief,
    "",
    "The agent is being evaluated on consultative selling (penasihat dipercayai, bukan jurujual terdesak). Grade the transcript strictly against this sales methodology:",
    DEFAULT_SALES_METHODOLOGY,
    "",
    "Core Coaching Principles:",
    "1. NO GENERIC TEXTBOOK ADVICE: In improvement_areas and strengths, you MUST quote or specifically reference the agent's actual words from the transcript (e.g. where they pushed death scenarios, asked for IC prematurely, or handled an objection smoothly).",
    "2. SPOKEN MALAYSIAN SCRIPT: The better_response_example MUST be written in natural, fluent spoken Bahasa Melayu (the way an experienced MDRT/agency leader talks in front of a real Malaysian prospect), NOT rigid academic text.",
    "3. HONEST & CALIBRATED SCORING: If the agent relied on scare tactics, guilt, or rushed closing without discovering budget limits and understanding household priorities, reflect that honestly in the score (do not give an unearned 80-90; award 50-65 with constructive feedback on how to fix it).",
    "",
    "Approved knowledge available to fact-check what the agent claimed (if any):",
    factCheckChunks.length > 0 ? factCheckChunks.join("\n\n") : "(none available)",
    "",
    "Full Transcript to evaluate:",
    transcript,
  ].join("\n");

  const orgLanguage = await getOrgLanguage(request);
  const { object: report, usage } = await generateObject({
    model: completionModel(credentials.deepseek),
    abortSignal: createRouteAbortSignal(request.signal),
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
      model: COMPLETION_MODEL_ID,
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
