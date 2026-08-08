import { NextRequest, NextResponse } from "next/server";
import { RecordingAnalysisError, generateRecordingAnalysis } from "@/lib/roleplay/recordingAnalysis";

/**
 * docs/adr.md ADR-040 #8 — "Analyze a Recording" analysis step only (the
 * transcription step is a Laravel-side queued job, Slice 3 — this route
 * never touches audio). /llm/* namespace per ADR-004.
 */
export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const recordingAnalysisId = body?.recordingAnalysisId;

  if (typeof recordingAnalysisId !== "number") {
    return NextResponse.json({ message: "recordingAnalysisId is required." }, { status: 422 });
  }

  try {
    const result = await generateRecordingAnalysis(request, recordingAnalysisId);
    return NextResponse.json(result);
  } catch (error) {
    if (error instanceof RecordingAnalysisError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/recording-analysis] unexpected error", error);
    return NextResponse.json({ message: "The analysis couldn't be generated. Please try again." }, { status: 502 });
  }
}
