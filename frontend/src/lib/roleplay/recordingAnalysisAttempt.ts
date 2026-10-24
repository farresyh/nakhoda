/** Recording-specific attempt identity shared by browser and route. */
export type AnalysisAttempt = { attempt_token: string; expected_version: number };

export function isAnalysisAttempt(value: unknown): value is AnalysisAttempt {
  if (!value || typeof value !== "object") return false;
  const attempt = value as Partial<AnalysisAttempt>;
  return typeof attempt.attempt_token === "string"
    && /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(attempt.attempt_token)
    && Number.isSafeInteger(attempt.expected_version)
    && attempt.expected_version! >= 0
    && attempt.expected_version! < Number.MAX_SAFE_INTEGER;
}

type ReviewDependencies<T extends AttemptRecording, R> = {
  uuid: () => string;
  save: (id: number, transcript: string) => Promise<T>;
  run: (id: number, attempt: AnalysisAttempt) => Promise<R>;
};

/** Called only by a deliberate click, never polling/reconciliation. */
export async function runReviewedAnalysis<T extends AttemptRecording, R>(recording: T, draft: string, deps: ReviewDependencies<T, R>): Promise<R> {
  const checkReview = (value: T) => {
    if (value.status !== "ready_for_review" || !Number.isSafeInteger(value.analysis_version)
      || value.analysis_version! < 0 || value.analysis_version! >= Number.MAX_SAFE_INTEGER) {
      throw new RecordingAnalysisError("Refresh this recording before analyzing: a current analysis version is required.", 409);
    }
  };
  checkReview(recording);
  const attempt_token = deps.uuid();
  const reviewed = draft !== recording.transcript ? await deps.save(recording.id, draft) : recording;
  checkReview(reviewed);
  return deps.run(reviewed.id, { attempt_token, expected_version: reviewed.analysis_version! });
}

export class RecordingAnalysisError extends Error {
  constructor(message: string, public status: number) {
    super(message);
    this.name = "RecordingAnalysisError";
  }
}

export const ANALYSIS_FAILURE_MESSAGE = "The analysis could not be completed. Its outcome may be unknown. Review the status before starting a new analysis.";

export function recordingErrorClass(error: unknown): string {
  const name = error instanceof Error ? error.name : "Error";
  return ["Error", "TypeError", "RangeError", "SyntaxError", "AbortError", "TimeoutError", "RecordingAnalysisError"].includes(name) ? name : "Error";
}

type AttemptRecording = { id: number; status: string; analysis_version?: number; transcript: string | null };
type AnalysisResult = { recording_analysis: AttemptRecording };
export type AnalysisOutput = { analysis_summary: string; analysis_moments: unknown[]; transcript: string };
type AttemptDependencies = {
  backend: (path: string, options: RequestInit) => Promise<Response>;
  generate: (recording: AttemptRecording, signal: AbortSignal) => Promise<AnalysisOutput>;
};

function isCompletedAttempt(value: unknown, id: number, version: number): value is AnalysisResult {
  const recording = (value as AnalysisResult | null)?.recording_analysis;
  return recording?.id === id && recording?.status === "completed" && recording?.analysis_version === version;
}

export const ANALYSIS_WORK_BUDGET_MS = 240_000;
export const ANALYSIS_HTTP_BUDGET_MS = 10_000;

// Race as well as abort: an uncooperative operation cannot keep the route open.
// Callers must check the signal between stages so late work cannot start a stage.
async function withDeadline<T>(milliseconds: number, operation: (signal: AbortSignal) => Promise<T>): Promise<T> {
  const controller = new AbortController();
  let timer: ReturnType<typeof setTimeout> | undefined;
  const expired = new Promise<never>((_resolve, reject) => {
    timer = setTimeout(() => {
      const error = new DOMException("Recording operation deadline exceeded.", "TimeoutError");
      controller.abort(error);
      reject(error);
    }, milliseconds);
  });
  try {
    return await Promise.race([operation(controller.signal), expired]);
  } finally {
    clearTimeout(timer);
  }
}

/** No provider work is permitted before the backend acknowledges ownership. */
export async function runAnalysisAttempt(id: number, attempt: AnalysisAttempt, deps: AttemptDependencies): Promise<AnalysisResult> {
  if (!isAnalysisAttempt(attempt)) throw new RecordingAnalysisError("Invalid analysis claim identity.", 422);
  const base = `/api/recording-analyses/${id}`;
  // Include response-body consumption in each independent HTTP deadline.
  const readBackendJson = async (path: string, options: RequestInit, signal: AbortSignal) => {
    const response = await deps.backend(path, { ...options, signal });
    return { ok: response.ok, status: response.status, body: response.ok ? await response.json() : null };
  };
  const backendJson = (path: string, options: RequestInit) => withDeadline(ANALYSIS_HTTP_BUDGET_MS,
    signal => readBackendJson(path, options, signal));
  // Preflight capability and claim share ONE HTTP budget. An old backend must
  // be rejected before its tokenless start endpoint can mutate any state.
  const claim = await withDeadline(ANALYSIS_HTTP_BUDGET_MS, async (signal) => {
    const preflight = await readBackendJson(base, { method: "GET", cache: "no-store" }, signal);
    if (!preflight.ok) throw new RecordingAnalysisError("This recording could not be read. Refresh before trying again.", preflight.status);
    const current = preflight.body?.recording_analysis;
    if (current?.id !== id || current?.status !== "ready_for_review"
      || current?.analysis_version !== attempt.expected_version) {
      throw new RecordingAnalysisError("The recording/backend version is not ready for this analysis. Refresh before trying again.", 409);
    }
    signal.throwIfAborted();
    return readBackendJson(`${base}/start-analysis`, { method: "POST", body: JSON.stringify(attempt) }, signal);
  });
  if (!claim.ok) throw new RecordingAnalysisError("This recording could not be claimed. Refresh its status before trying again.", claim.status);
  const ack = claim.body;
  const recording = ack?.recording_analysis;
  if (ack?.attempt_token !== attempt.attempt_token || ack?.analysis_version !== attempt.expected_version + 1
    || recording?.analysis_version !== ack.analysis_version || recording?.id !== id || recording?.status !== "analyzing") {
    throw new RecordingAnalysisError("The backend did not acknowledge the analysis claim. Refresh before trying again.", 409);
  }
  const fence = { attempt_token: attempt.attempt_token, analysis_version: ack.analysis_version as number };
  try {
    const output = await withDeadline(ANALYSIS_WORK_BUDGET_MS, signal => deps.generate(recording, signal));
    // Freeze once. A transport retry must never regenerate or change the payload.
    const body = JSON.stringify({ ...output, ...fence });
    const save = async () => {
      const response = await backendJson(`${base}/analysis`, { method: "PUT", body });
      if (!response.ok) throw new RecordingAnalysisError("The analysis was generated but could not be saved.", response.status);
      const result = response.body;
      if (!isCompletedAttempt(result, id, fence.analysis_version)) throw new RecordingAnalysisError("The save was not acknowledged.", 502);
      return result as AnalysisResult;
    };
    try {
      return await save();
    } catch {
      // Generic GET never exposes the token. Monotonic version + completed
      // identifies this outcome even when the successful PUT response was lost.
      const response = await backendJson(base, { method: "GET", cache: "no-store" }).catch(() => null);
      const result = response?.ok ? response.body : null;
      if (isCompletedAttempt(result, id, fence.analysis_version)) return result;
      if (result?.recording_analysis?.analysis_version > fence.analysis_version) {
        throw new RecordingAnalysisError("A newer analysis attempt owns this recording.", 409);
      }
      return await save();
    }
  } catch (error) {
    console.error("[llm/recording-analysis] attempt failed", recordingErrorClass(error));
    const settled = await backendJson(`${base}/analysis`, { method: "PUT", body: JSON.stringify({ ...fence, analysis_error: ANALYSIS_FAILURE_MESSAGE }) }).catch(() => null);
    if (settled?.ok && isCompletedAttempt(settled.body, id, fence.analysis_version)) return settled.body;
    throw new RecordingAnalysisError(ANALYSIS_FAILURE_MESSAGE, 502);
  }
}
