import { NextRequest, NextResponse } from "next/server";
import { TranscriptionError, transcribeAudio } from "@/lib/ai/transcription";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * Universal short voice-to-text (docs/adr.md ADR-040 #1/#3) — wired into all
 * 4 chat surfaces via VoiceRecordButton. Multipart POST (an "audio" file
 * field), never JSON — Vercel's 4.5MB Route Handler body cap (ADR-040 #5) is
 * exactly why this route only ever handles short clips; long-recording
 * uploads for "Analyze a Recording" go straight to R2 instead (Slice 3/4).
 */
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  const form = await request.formData().catch(() => null);
  const audio = form?.get("audio");

  if (!(audio instanceof File)) {
    return NextResponse.json({ message: 'An "audio" file field is required.' }, { status: 422 });
  }

  try {
    const text = await transcribeAudio(request, audio);
    return NextResponse.json({ text });
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof TranscriptionError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/transcribe] unexpected error", error);
    return NextResponse.json({ message: "Transcription failed. Please try again." }, { status: 502 });
  }
}
