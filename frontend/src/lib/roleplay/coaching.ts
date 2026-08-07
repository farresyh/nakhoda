import { generateObject } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { backendFetch } from "@/lib/server/backendFetch";
import { resolveLanguageName } from "@/lib/roleplay/language";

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
 */
// Real bug found 2026-08-08: a bare language code buried at the end of a
// long prompt was ignored by DeepSeek's structured-output path — the report
// came back in English despite session.language being "ms". Moving the
// instruction into `system` (read first, not diluted by the transcript) and
// naming the language explicitly (see language.ts) fixes this — same
// language.ts helper generateRoundFeedback() in completion.ts uses, since
// the same "bare code doesn't stick" failure mode turned out to affect that
// plain-text call site too, just less consistently.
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
  const messages: Array<{ role: string; content: string; round_feedback?: string | null }> = session.messages ?? [];

  const transcript = messages
    .map((m) => `${m.role === "agent" ? "Agent" : "Customer"}: ${m.content}`)
    .join("\n");
  const agentText = messages.filter((m) => m.role === "agent").map((m) => m.content).join(" ");

  const factCheckChunks = await fetchFactCheckChunks(request, agentText, session.product_id);

  // ADR-033 #5 — Quick Drill's wrap-up rolls up the 5 round_feedback tips
  // already generated live during the session, rather than re-analyzing the
  // full transcript from scratch the way a full-scenario report does.
  const isQuickDrill = session.mode === "quick_drill";
  const roundFeedbackSummary = messages
    .filter((m) => m.role === "agent" && m.round_feedback)
    .map((m, i) => `Round ${i + 1} tip: ${m.round_feedback}`)
    .join("\n");

  // ADR-034 #4b — when set, this becomes the primary grading rubric,
  // supplementing (not replacing) the generic coaching criteria below.
  const methodologyRubric = session.evaluation_method
    ? [
        "",
        "Grade primarily against this specific sales methodology the agent is expected to follow:",
        session.evaluation_method,
      ]
    : [];

  const prompt = isQuickDrill
    ? [
        `You are a sales coach wrapping up a completed "Quick Drill" training session (5 rounds, training focus: ${session.training_type_name}, difficulty: ${session.difficulty}).`,
        "The trainee already received a short coaching tip after each of the 5 rounds during the session itself. Your job now is to roll those up into one overall score and summary — not to re-analyze the transcript from scratch.",
        ...methodologyRubric,
        "",
        "The 5 per-round tips already given:",
        roundFeedbackSummary || "(no per-round tips were recorded)",
        "",
        "Full transcript, for reference only:",
        transcript,
        "",
        "Give an overall score and a concise summary consistent with the per-round tips above — don't contradict them, synthesize them.",
      ].join("\n")
    : [
        `You are a sales coach reviewing a completed role-play training transcript. Scenario: "${session.scenario_title}" (training focus: ${session.training_type_name}, difficulty: ${session.difficulty}).`,
        "The agent is the trainee being coached; the customer turns were played by an AI simulating this situation:",
        session.situation_brief,
        ...methodologyRubric,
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
  const { object: report } = await generateObject({
    model: completionModel(credentials.deepseek_api_key ?? undefined),
    schema: coachingSchema,
    system: coachingLanguageInstruction(orgLanguage),
    prompt,
  });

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
