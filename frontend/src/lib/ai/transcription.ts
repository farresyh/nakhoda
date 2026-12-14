import { NextRequest } from "next/server";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { TRANSCRIPTION_MODEL_ID } from "@/lib/ai/provider";
import { createRouteAbortSignal } from "@/lib/ai/routeError";
import { recordLlmUsage } from "@/lib/llmUsage";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * docs/adr.md ADR-084 (short-clip path only — long-upload transcription for
 * "Analyze a Recording" is a separate flow through R2,
 * backend/app/Services/OpenAiTranscriptionService.php, not this route).
 *
 * OpenAI `gpt-transcribe` via the standard `/v1/audio/transcriptions`
 * multipart endpoint — supersedes ADR-042's DeepInfra whisper-large-v3-turbo.
 * Better word error rate, and a native `languages` LIST (plural) so a rojak
 * BM+English voice note no longer forces a single-language hint. Plain fetch,
 * no SDK — same one-endpoint-doesn't-need-a-package reasoning as before.
 *
 * DeepInfra stays a documented dormant fallback: `git revert` this file to
 * restore it. `DEEPINFRA_API_KEY` / `byok_deepinfra_api_key_encrypted` are
 * kept in place.
 */
const OPENAI_TRANSCRIPTIONS_URL = "https://api.openai.com/v1/audio/transcriptions";

const TRANSCRIPTION_MODEL = TRANSCRIPTION_MODEL_ID;

// ADR-040 #11's 3-minute cap is enforced primarily client-side (the recorder
// auto-stops itself); this is a defense-in-depth request-size guard. Kept
// below OpenAI's hard 25MB /v1/audio/transcriptions limit with wide headroom
// for a 3-minute clip.
const MAX_SHORT_CLIP_BYTES = 20 * 1024 * 1024;

export class TranscriptionError extends Error {
  constructor(
    message: string,
    public status: number
  ) {
    super(message);
  }
}

async function resolveLanguageHints(request: NextRequest): Promise<string[]> {
  // docs/adr.md ADR-084 — supersedes ADR-040 #14 / ADR-062 #2's "hint only
  // when exactly one language is enabled" for this path. gpt-transcribe takes
  // a list of expected input languages, so pass every language the org has
  // enabled (1 or 2 today); pass nothing when none is configured and let the
  // model auto-detect. Reuses ADR-023/037's enabled_languages, same source as
  // every other language-aware call site.
  try {
    const res = await backendFetch(request, "/api/system-settings", { method: "GET" });
    if (!res.ok) return [];
    const data = await res.json();
    const enabled: unknown = data?.enabled_languages;
    return Array.isArray(enabled) ? enabled.filter((l): l is string => typeof l === "string") : [];
  } catch {
    return [];
  }
}

export async function transcribeAudio(request: NextRequest, audio: File): Promise<string> {
  if (audio.size === 0) {
    throw new TranscriptionError("No audio was recorded.", 422);
  }
  if (audio.size > MAX_SHORT_CLIP_BYTES) {
    throw new TranscriptionError("Recording is too long — keep short voice notes under 3 minutes.", 413);
  }

  const credentials = await getLlmCredentials(request, "member", ["openai"]);
  // A BYOK org's single OpenAI key (embeddings + roleplay + transcription,
  // ADR-035 #1) covers this; platform mode uses the dedicated
  // OPENAI_TRANSCRIBE_API_KEY (ADR-084).
  const apiKey = credentials.openai ?? process.env.OPENAI_TRANSCRIBE_API_KEY;
  if (!apiKey) {
    throw new TranscriptionError("Voice transcription isn't configured yet.", 503);
  }

  const languages = await resolveLanguageHints(request);

  const form = new FormData();
  form.set("file", audio, audio.name || "recording.webm");
  form.set("model", TRANSCRIPTION_MODEL);
  for (const language of languages) {
    form.append("languages[]", language);
  }

  const res = await fetch(OPENAI_TRANSCRIPTIONS_URL, {
    method: "POST",
    signal: createRouteAbortSignal(request.signal),
    headers: { Authorization: `Bearer ${apiKey}` },
    body: form,
  });

  if (!res.ok) {
    const body = await res.text().catch(() => "");
    console.error("[ai/transcription] OpenAI transcription failed", res.status, body);
    throw new TranscriptionError("Transcription failed. Please try again.", 502);
  }

  const data = await res.json().catch(() => null);
  if (typeof data?.text !== "string") {
    throw new TranscriptionError("Transcription returned an unexpected response.", 502);
  }

  // docs/adr.md ADR-069 #4 — OpenAI reports audio length in `usage.seconds`
  // (duration-billed responses). Fail-open: never let a usage-logging problem
  // break a transcription the agent already got. If a response is token-billed
  // instead, the row is skipped (the Usage Analytics cost column is
  // estimates-only).
  const seconds: unknown = data?.usage?.seconds ?? data?.duration;
  if (typeof seconds === "number") {
    try {
      await recordLlmUsage(request, {
        provider: "openai",
        model: TRANSCRIPTION_MODEL,
        purpose: "transcription_short",
        audio_seconds: Math.round(seconds),
      });
    } catch (error) {
      console.error("[ai/transcription] failed to record llm usage", error);
    }
  }

  return data.text;
}
