import { NextRequest } from "next/server";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * docs/adr.md ADR-040 #2/#6 (short-clip path only — long-upload transcription
 * for "Analyze a Recording" is Slice 3/4, a separate flow through R2, not
 * this route). Plain fetch against Groq's OpenAI-compatible endpoint, no SDK
 * dependency — same one-endpoint-doesn't-need-a-package reasoning as the
 * backend's OpenAiEmbeddingService.
 */
const GROQ_TRANSCRIPTIONS_URL = "https://api.groq.com/openai/v1/audio/transcriptions";
const GROQ_TRANSCRIPTION_MODEL = "whisper-large-v3-turbo";

// ADR-040 #11's 3-minute cap is enforced primarily client-side (the recorder
// auto-stops itself); this is a defense-in-depth request-size guard, not a
// precise duration check — audio duration isn't knowable server-side without
// decoding the file. Groq's own request-size ceiling is 25MB; leave headroom.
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
  // docs/adr.md ADR-040 #14 — explicit language hint to Groq only when the
  // org has exactly one language enabled; two enabled (or the null/default
  // case) means auto-detect, reusing ADR-023/037's enabled_languages exactly
  // as every other language-aware call site does.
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
  const apiKey = credentials.groq_api_key ?? process.env.GROQ_API_KEY;
  if (!apiKey) {
    throw new TranscriptionError("Voice transcription isn't configured yet.", 503);
  }

  const language = await resolveLanguageHint(request);

  const groqForm = new FormData();
  groqForm.set("file", audio, audio.name || "recording.webm");
  groqForm.set("model", GROQ_TRANSCRIPTION_MODEL);
  groqForm.set("response_format", "json");
  if (language) groqForm.set("language", language);

  const res = await fetch(GROQ_TRANSCRIPTIONS_URL, {
    method: "POST",
    headers: { Authorization: `Bearer ${apiKey}` },
    body: groqForm,
  });

  if (!res.ok) {
    const body = await res.text().catch(() => "");
    console.error("[ai/transcription] Groq transcription failed", res.status, body);
    throw new TranscriptionError("Transcription failed. Please try again.", 502);
  }

  const data = await res.json().catch(() => null);
  if (typeof data?.text !== "string") {
    throw new TranscriptionError("Transcription returned an unexpected response.", 502);
  }
  return data.text;
}
