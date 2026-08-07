import { generateObject } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { completionModel } from "@/lib/ai/provider";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * ROLE-8/9 (docs/prd.md §11), docs/adr.md ADR-026 #4/#5. Structured output
 * (generateObject, not streamText) against the full transcript plus relevant
 * approved knowledge (to fact-check what the agent said) — fired once, right
 * after the session is ended, in one synchronous round-trip (no async job,
 * same reasoning as ADR-026 #5). score is always surfaced with an explicit
 * "training aid, not an official employee assessment" label (ROLE-9,
 * USER-6) — that label lives in the frontend component, not here.
 */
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
    .map((m) => `${m.role === "agent" ? "Agent" : "Customer"}: ${m.content}`)
    .join("\n");
  const agentText = messages.filter((m) => m.role === "agent").map((m) => m.content).join(" ");

  const factCheckChunks = await fetchFactCheckChunks(request, agentText, session.product_id);

  const { object: report } = await generateObject({
    model: completionModel(),
    schema: coachingSchema,
    prompt: [
      `You are a sales coach reviewing a completed role-play training transcript. Scenario: "${session.scenario_title}" (training focus: ${session.training_type_name}, difficulty: ${session.difficulty}).`,
      "The agent is the trainee being coached; the customer turns were played by an AI simulating this situation:",
      session.situation_brief,
      "",
      "Approved knowledge available to fact-check what the agent claimed (if any):",
      factCheckChunks.length > 0 ? factCheckChunks.join("\n\n") : "(none available)",
      "",
      "Full transcript:",
      transcript,
      "",
      "Give specific, actionable coaching feedback grounded in what actually happened in this transcript — not generic sales advice.",
      `Write this entire coaching report in ${session.language}.`,
    ].join("\n"),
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
