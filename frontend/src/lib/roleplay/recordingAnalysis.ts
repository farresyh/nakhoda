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

function stage1LanguageInstruction(languageCode: string): string {
  const name = resolveLanguageName(languageCode);
  return [
    `You are an expert sales transcription and dialogue analyst specializing in Malaysian insurance/takaful advisory meetings.`,
    `Your role is to structure raw transcripts into clear dialogue turns ([Ejen] vs [Klien]) and extract the prospect's background profile.`,
    `Write the client_profile values in ${name}. If any detail was not mentioned in the audio, state "Tidak dinyatakan dalam rakaman" or "Anggaran: ...".`,
    `Only the JSON field/key names themselves stay in English (that's the schema, not the content).`,
  ].join(" ");
}

function stage2LanguageInstruction(languageCode: string): string {
  const name = resolveLanguageName(languageCode);
  return [
    `You are a master consultative sales coach evaluating an agent's client meeting transcript.`,
    `Write your entire evaluation (executive_summary, pillar names, and each moment's quote/client_context/issue/suggestion/better_response_example/why) in ${name}.`,
    `The better_response_example MUST be written as a natural, word-for-word spoken script in Malaysian context (natural spoken Bahasa Melayu/rojak).`,
    `Only the JSON field/key names themselves stay in English (that's the schema, not the content).`,
  ].join(" ");
}

const stage1StructuringSchema = z.object({
  structured_transcript: z
    .string()
    .describe("The formatted transcript with clear [Ejen] and [Klien] speaker tags on each conversational turn."),
  client_profile: z.object({
    background: z
      .string()
      .describe("Prospect profile: estimated age, family members/dependents, occupation/retirement status, or 'Tidak dinyatakan dalam rakaman'."),
    main_needs: z
      .string()
      .describe("Prospect core needs, medical/health concerns, income protection worries, or 'Tidak dinyatakan dalam rakaman'."),
    budget_context: z
      .string()
      .describe("Prospect affordability context, discussed monthly contribution, or 'Tidak dinyatakan dalam rakaman'."),
    outcome_status: z
      .string()
      .describe("Session outcome or next steps agreed upon (e.g. agreed to policy, requested time to discuss with family, or rejected)."),
  }),
});

const stage2CoachingSchema = z.object({
  overall_score: z
    .number()
    .min(0)
    .max(100)
    .describe("Overall consultative selling score (0-100) based on adherence to the sales methodology."),
  pillar_scores: z.object({
    discovery: z.number().min(0).max(100).describe("Score for Problem & Fact Discovery (Penerokaan)"),
    presentation: z.number().min(0).max(100).describe("Score for Solution & Plan Presentation (Pembentangan)"),
    objection_handling: z.number().min(0).max(100).describe("Score for Handling Client Hesitations/Objections (Pengendalian Bantahan)"),
    closing: z.number().min(0).max(100).describe("Score for Closing & Next Step Agreement (Penutupan)"),
  }),
  executive_summary: z
    .string()
    .describe("A concise coaching summary of how the agent performed against the consultative sales methodology, highlighting key strengths and areas of growth."),
  analysis_moments: z
    .array(
      z.object({
        pillar: z
          .string()
          .describe("Sales pillar name, e.g. 'Penerokaan Masalah', 'Pembentangan Pelan', 'Pengendalian Bantahan', 'Penutupan'."),
        client_context: z
          .string()
          .describe("A brief note or quote of what the client said right before this moment that prompted the agent."),
        quote: z
          .string()
          .describe("A short direct quote of the agent's actual words in the transcript."),
        issue: z
          .string()
          .describe("What was wrong, missed, or could be improved about this moment, judged against the sales methodology — or what the agent did well."),
        score: z
          .number()
          .min(0)
          .max(100)
          .describe("Score for how well the agent's quoted words followed the methodology in this specific moment (0-100)."),
        suggestion: z
          .string()
          .describe("Concrete strategic advice on how the agent could have approached this moment better."),
        better_response_example: z
          .string()
          .describe("One concrete, word-for-word spoken Malaysian script (in natural spoken Bahasa Melayu) that the agent could literally say to the customer in this situation."),
        why: z
          .string()
          .describe("Why the suggested alternative script works better psychologically and consultatively."),
      })
    )
    .describe("3 to 6 key moment findings across the whole conversation, ordered from most important to least."),
});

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
  const model = roleplayCompletionModel(credentials.openai_api_key ?? undefined);

  // ---------------------------------------------------------------------------
  // Stage 1: Dialogue Structuring & Prospect Profile Extraction (Pre-Pass)
  // ---------------------------------------------------------------------------
  let stage1Result: z.infer<typeof stage1StructuringSchema>;
  try {
    const stage1Prompt = [
      "You are analyzing a raw transcript from a real face-to-face or phone sales meeting in Malaysia between an insurance/takaful agent and a prospect/client.",
      "The meeting may contain casual banter, small talk, background stories, or rambling from the client alongside product discussions.",
      "",
      "TASK 1: Structure the transcript into clean, readable dialogue turns with clear speaker tags: `[Ejen]` and `[Klien]`.",
      "TASK 2: Extract the prospect's background, needs, budget context, and session outcome into the client_profile object.",
      "If any profile field was not mentioned in the perbualan, explicitly state 'Tidak dinyatakan dalam rakaman' or 'Anggaran: ...'.",
      "",
      "Raw transcript:",
      recording.transcript,
    ].join("\n");

    const result1 = await generateObject({
      model,
      schema: stage1StructuringSchema,
      system: stage1LanguageInstruction(orgLanguage),
      prompt: stage1Prompt,
    });
    stage1Result = result1.object;
  } catch (error) {
    console.error("[llm/recording-analysis] Stage 1 structuring failed", error);
    await reportFailure(request, recordingAnalysisId, "The dialogue structuring step couldn't be completed. Please try again.");
    throw new RecordingAnalysisError("The analysis couldn't be generated. Please try again.", 502);
  }

  // ---------------------------------------------------------------------------
  // Stage 2: Consultative Sales Methodology Deep Evaluation (Coaching-Pass)
  // ---------------------------------------------------------------------------
  let stage2Result: z.infer<typeof stage2CoachingSchema>;
  try {
    const stage2Prompt = [
      "You are a sales coach reviewing an agent's performance in a real client conversation.",
      "The agent is trained on this consultative selling methodology:",
      DEFAULT_SALES_METHODOLOGY,
      "",
      "Client Profile extracted from conversation:",
      JSON.stringify(stage1Result.client_profile, null, 2),
      "",
      "Structured Transcript of the meeting:",
      stage1Result.structured_transcript,
      "",
      "Review the agent's specific spoken turns [Ejen] against the sales methodology.",
      "Evaluate the 4 sales pillars (Discovery, Presentation, Objection Handling, Closing).",
      "Identify 3 to 6 notable moments where the agent followed it well or deviated.",
      "For each moment, quote the agent's words, note the client trigger, score the turn (0-100), explain the issue, and provide a word-for-word Malaysian spoken script example in better_response_example.",
    ].join("\n");

    const result2 = await generateObject({
      model,
      schema: stage2CoachingSchema,
      system: stage2LanguageInstruction(orgLanguage),
      prompt: stage2Prompt,
    });
    stage2Result = result2.object;
  } catch (error) {
    console.error("[llm/recording-analysis] Stage 2 coaching evaluation failed", error);
    await reportFailure(request, recordingAnalysisId, "The coaching evaluation step couldn't be completed. Please try again.");
    throw new RecordingAnalysisError("The analysis couldn't be generated. Please try again.", 502);
  }

  // ---------------------------------------------------------------------------
  // Stage 3: Packaging & Storage
  // ---------------------------------------------------------------------------
  const structuredSummary = JSON.stringify({
    overall_score: stage2Result.overall_score,
    pillar_scores: stage2Result.pillar_scores,
    client_profile: stage1Result.client_profile,
    executive_summary: stage2Result.executive_summary,
  });

  const putPayload = {
    analysis_summary: structuredSummary,
    analysis_moments: stage2Result.analysis_moments,
    transcript: stage1Result.structured_transcript,
  };

  const putRes = await backendFetch(request, `/api/recording-analyses/${recordingAnalysisId}/analysis`, {
    method: "PUT",
    body: JSON.stringify(putPayload),
  });

  if (!putRes.ok) {
    throw new RecordingAnalysisError("The analysis was generated but could not be saved.", putRes.status);
  }

  return putRes.json();
}
