import { generateObject } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { roleplayCompletionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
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

function analysisLanguageInstruction(languageCode: string): string {
  const name = resolveLanguageName(languageCode);
  return [
    `Write this entire analysis in ${name}.`,
    `Every string value in your JSON output — analysis_summary, and each moment's quote/issue/suggestion/why — must be written entirely in ${name}, not English, unless ${name} literally is English.`,
    "Only the JSON field/key names themselves stay in English (that's the schema, not the content).",
  ].join(" ");
}

const analysisSchema = z.object({
  analysis_summary: z.string().describe("A short overall summary of how this real client conversation went against the sales methodology."),
  analysis_moments: z
    .array(
      z.object({
        quote: z.string().describe("A short direct quote from the agent's own words in the transcript."),
        issue: z.string().describe("What was wrong, missed, or could be improved about this moment, judged against the sales methodology — or what the agent did well, if this moment is a strength."),
        score: z.number().min(0).max(100).describe("How well the agent's quoted words followed the sales methodology in this specific moment, 0-100."),
        suggestion: z.string().describe("A concrete, better way the agent could have said this."),
        better_response_example: z.string().describe("One concrete example response the agent could literally say to the customer in this situation, written word-for-word as a script in the customer's language."),
        why: z.string().describe("Why the suggested alternative works better."),
      })
    )
    .describe("Moment-by-moment findings across the whole conversation, most important first."),
});

/**
 * docs/adr.md ADR-040 #8 — "Analyze a Recording" reuses the same
 * DEFAULT_SALES_METHODOLOGY and the same GPT-4o override (ADR-039 #3/#7) the
 * client was specifically impressed by for On-the-Spot Coach — deliberately
 * NOT completionModel() (DeepSeek), unlike the full-scenario coaching report
 * (coaching.ts), which stays on the platform default.
 */
export class RecordingAnalysisError extends Error {
  constructor(
    message: string,
    public status: number
  ) {
    super(message);
  }
}

async function beginAnalysis(request: NextRequest, recordingAnalysisId: number) {
  const res = await backendFetch(request, `/api/recording-analyses/${recordingAnalysisId}/start-analysis`, {
    method: "POST",
  });
  if (!res.ok) {
    const body = await res.json().catch(() => null);
    throw new RecordingAnalysisError(body?.message ?? "This recording is not ready to be analyzed right now.", res.status);
  }
  const { recording_analysis: recordingAnalysis } = await res.json();
  return recordingAnalysis;
}

async function reportFailure(request: NextRequest, recordingAnalysisId: number, message: string) {
  await backendFetch(request, `/api/recording-analyses/${recordingAnalysisId}/analysis`, {
    method: "PUT",
    body: JSON.stringify({ analysis_error: message }),
  }).catch(() => {});
}

export async function generateRecordingAnalysis(request: NextRequest, recordingAnalysisId: number) {
  const recording = await beginAnalysis(request, recordingAnalysisId);

  const credentials = await getLlmCredentials(request);
  const orgLanguage = await getOrgLanguage(request);

  const prompt = [
    "You are a sales coach reviewing a transcript of a real client meeting an agent uploaded for feedback — this is NOT a role-play simulation, it's a genuine past conversation.",
    "The agent's training follows this sales methodology. Identify specific moments in the transcript where the agent's own words followed it well or deviated from it:",
    DEFAULT_SALES_METHODOLOGY,
    "",
    "Full transcript (may include filler, speech-recognition errors, and both sides of the conversation if a customer was present):",
    recording.transcript,
    "",
    "For each notable moment, quote the agent's actual words, explain the issue against the methodology (or what they did well), score how well the agent's quoted words followed the methodology in that moment (0-100), suggest a concretely better alternative, and give one example response the agent could literally say in the customer's language. Ground every point in what genuinely happened in this transcript, not generic sales advice. The score is a training aid, not an official employee assessment.",
  ].join("\n");

  let analysis: z.infer<typeof analysisSchema>;
  try {
    const result = await generateObject({
      model: roleplayCompletionModel(credentials.openai_api_key ?? undefined),
      schema: analysisSchema,
      system: analysisLanguageInstruction(orgLanguage),
      prompt,
    });
    analysis = result.object;
  } catch (error) {
    console.error("[llm/recording-analysis] generation failed", error);
    await reportFailure(request, recordingAnalysisId, "The analysis couldn't be generated. Please try again.");
    throw new RecordingAnalysisError("The analysis couldn't be generated. Please try again.", 502);
  }

  const putRes = await backendFetch(request, `/api/recording-analyses/${recordingAnalysisId}/analysis`, {
    method: "PUT",
    body: JSON.stringify(analysis),
  });
  if (!putRes.ok) {
    throw new RecordingAnalysisError("The analysis was generated but could not be saved.", putRes.status);
  }

  return putRes.json();
}
