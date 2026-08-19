import { NextRequest } from "next/server";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { recordLlmUsage } from "@/lib/llmUsage";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * docs/adr.md ADR-040 #2/#6, provider per ADR-042 (short-clip path only —
 * long-upload transcription for "Analyze a Recording" is Slice 3/4, a
 * separate flow through R2, backend/app/Services/DeepInfraTranscriptionService.php,
 * not this route). Plain fetch against DeepInfra's custom REST endpoint (NOT
 * OpenAI-compatible — different from the old Groq call this replaced), no
 * SDK dependency — same one-endpoint-doesn't-need-a-package reasoning as the
 * backend's OpenAiEmbeddingService.
 */
const DEEPINFRA_TRANSCRIPTIONS_URL = "https://api.deepinfra.com/v1/inference/openai/whisper-large-v3-turbo";

// ADR-040 #11's 3-minute cap is enforced primarily client-side (the recorder
// auto-stops itself); this is a defense-in-depth request-size guard, not a
// precise duration check — audio duration isn't knowable server-side without
// decoding the file. A live test (ADR-042 #3) confirmed DeepInfra accepts
// 27MB/30-minute files in one request without error, so this ceiling is
// just headroom for a 3-minute clip, not a provider limit.
const MAX_SHORT_CLIP_BYTES = 20 * 1024 * 1024;

export class TranscriptionError extends Error {
  constructor(
    message: string,
    public status: number
  ) {
    super(message);
  }
}

async function resolveLanguageHint(request: NextRequest): Promise<string | undefined> {
  // docs/adr.md ADR-040 #14 — explicit language hint only when the org has
  // exactly one language enabled; two enabled (or the null/default case)
  // means auto-detect, reusing ADR-023/037's enabled_languages exactly as
  // every other language-aware call site does. Confirmed live (ADR-042 #3)
  // that DeepInfra's `language=ms` hint works the same way Groq's did.
  try {
    const res = await backendFetch(request, "/api/system-settings", { method: "GET" });
    if (!res.ok) return undefined;
    const data = await res.json();
    const enabled: string[] | null = data?.enabled_languages ?? null;
    return enabled?.length === 1 ? enabled[0] : undefined;
  } catch {
    return undefined;
  }
}

export async function transcribeAudio(request: NextRequest, audio: File): Promise<string> {
  if (audio.size === 0) {
    throw new TranscriptionError("No audio was recorded.", 422);
  }
  if (audio.size > MAX_SHORT_CLIP_BYTES) {
    throw new TranscriptionError("Recording is too long — keep short voice notes under 3 minutes.", 413);
  }

  const credentials = await getLlmCredentials(request);
  const apiKey = credentials.deepinfra_api_key ?? process.env.DEEPINFRA_API_KEY;
  if (!apiKey) {
    throw new TranscriptionError("Voice transcription isn't configured yet.", 503);
  }

  const language = await resolveLanguageHint(request);

  const deepinfraForm = new FormData();
  deepinfraForm.set("audio", audio, audio.name || "recording.webm");
  if (language) deepinfraForm.set("language", language);

  const res = await fetch(DEEPINFRA_TRANSCRIPTIONS_URL, {
    method: "POST",
    headers: { Authorization: `Bearer ${apiKey}` },
    body: deepinfraForm,
  });

  if (!res.ok) {
    const body = await res.text().catch(() => "");
    console.error("[ai/transcription] DeepInfra transcription failed", res.status, body);
    throw new TranscriptionError("Transcription failed. Please try again.", 502);
  }

  const data = await res.json().catch(() => null);
  if (typeof data?.text !== "string") {
    throw new TranscriptionError("Transcription returned an unexpected response.", 502);
  }

  // docs/adr.md ADR-069 #4 — `duration` (seconds, confirmed live via a real
  // DeepInfra call this session) is DeepInfra's own reported audio length,
  // NOT its `cost` field (confirmed wrong, ~100x over in that same live
  // call — ADR-042 #4/ADR-062, still true here). Fail-open: never let a
  // usage-logging problem break a transcription the agent already got.
  if (typeof data.duration === "number") {
    try {
      await recordLlmUsage(request, {
        provider: "deepinfra",
        model: "whisper-large-v3-turbo",
        purpose: "transcription_short",
        audio_seconds: Math.round(data.duration),
      });
    } catch (error) {
      console.error("[ai/transcription] failed to record llm usage", error);
    }
  }

  return data.text;
}
