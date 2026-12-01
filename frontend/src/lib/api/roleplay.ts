import { apiFetch, ApiError } from "./client";
import { leaderFetch, type Paginated } from "./helpers";
import type { KnowledgeBuilderMessage, Product } from "./knowledge";
import type { AnalysisAttempt } from "@/lib/roleplay/recordingAnalysisAttempt";

// ROLE-2 (docs/prd.md §8.5, docs/adr.md ADR-026 #6). Agent+leader read
// access; create/edit/toggle are leader-only (/api/leader/...). ADR-039 —
// evaluation_method is gone (methodology is a single embedded frontend
// default, DEFAULT_SALES_METHODOLOGY).
export type RoleplayTrainingType = {
  id: number;
  organization_id: number;
  name: string;
  status: "active" | "inactive";
};

export type RoleplayTrainingTypeInput = {
  name: string;
};

export async function listRoleplayTrainingTypes(): Promise<RoleplayTrainingType[]> {
  const data = await leaderFetch<{ roleplay_training_types: RoleplayTrainingType[] }>(
    "/api/roleplay-training-types"
  );
  return data.roleplay_training_types;
}

export async function createRoleplayTrainingType(
  input: RoleplayTrainingTypeInput
): Promise<RoleplayTrainingType> {
  const data = await leaderFetch<{ roleplay_training_type: RoleplayTrainingType }>(
    "/api/leader/roleplay-training-types",
    { method: "POST", body: JSON.stringify(input) }
  );
  return data.roleplay_training_type;
}

export async function updateRoleplayTrainingType(
  id: number,
  input: RoleplayTrainingTypeInput
): Promise<RoleplayTrainingType> {
  const data = await leaderFetch<{ roleplay_training_type: RoleplayTrainingType }>(
    `/api/leader/roleplay-training-types/${id}`,
    { method: "PUT", body: JSON.stringify(input) }
  );
  return data.roleplay_training_type;
}

export async function setRoleplayTrainingTypeStatus(
  id: number,
  status: "active" | "inactive"
): Promise<RoleplayTrainingType> {
  const data = await leaderFetch<{ roleplay_training_type: RoleplayTrainingType }>(
    `/api/leader/roleplay-training-types/${id}/${status === "active" ? "activate" : "deactivate"}`,
    { method: "POST" }
  );
  return data.roleplay_training_type;
}

// ROLE-4/12 (docs/prd.md §8.5), docs/adr.md ADR-017, ADR-026 #7. A single
// agent+leader-accessible resource — created_by=null is a shared,
// leader-authored scenario; created_by=<id> is private to that one agent.
// The backend, not this client, enforces who may edit which (ADR-026 #7) —
// a 403 from update/setRoleplayScenarioStatus means "not your scenario".
export type RoleplayScenario = {
  id: number;
  organization_id: number;
  created_by: number | null;
  // ADR-039 #7 — optional (nullable) since ADR-039; the form dropdown is no
  // longer required.
  training_type_id: number | null;
  product_id: number | null;
  title: string;
  customer_personality: string;
  difficulty: "easy" | "medium" | "hard";
  language: string;
  situation_brief: string;
  status: "active" | "inactive";
  // ADR-071 #4/#5 — 'manual' for every pre-existing create path;
  // 'ai_scenario_builder' is the only one where status defaults 'inactive'.
  creation_method: "manual" | "ai_scenario_builder";
  source_conversation_id: number | null;
  training_type?: RoleplayTrainingType;
  product?: Product | null;
  creator?: { id: number; name: string } | null;
};

export type RoleplayScenarioInput = {
  training_type_id?: number | null;
  product_id?: number | null;
  title: string;
  customer_personality: string;
  difficulty: "easy" | "medium" | "hard";
  situation_brief: string;
};

export async function listRoleplayScenarios(): Promise<RoleplayScenario[]> {
  const data = await leaderFetch<{ roleplay_scenarios: RoleplayScenario[] }>("/api/roleplay-scenarios");
  return data.roleplay_scenarios;
}

export async function createRoleplayScenario(input: RoleplayScenarioInput): Promise<RoleplayScenario> {
  const data = await leaderFetch<{ roleplay_scenario: RoleplayScenario }>("/api/roleplay-scenarios", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.roleplay_scenario;
}

export async function updateRoleplayScenario(
  id: number,
  input: Partial<RoleplayScenarioInput>
): Promise<RoleplayScenario> {
  const data = await leaderFetch<{ roleplay_scenario: RoleplayScenario }>(`/api/roleplay-scenarios/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.roleplay_scenario;
}

export async function setRoleplayScenarioStatus(
  id: number,
  status: "active" | "inactive"
): Promise<RoleplayScenario> {
  const data = await leaderFetch<{ roleplay_scenario: RoleplayScenario }>(
    `/api/roleplay-scenarios/${id}/${status === "active" ? "activate" : "deactivate"}`,
    { method: "POST" }
  );
  return data.roleplay_scenario;
}

// docs/adr.md ADR-071 — Scenario Builder, Builder's second
// mode. Chat turn shape is identical to Knowledge Builder's (same
// conversations/messages table), so KnowledgeBuilderMessage is reused
// as-is rather than duplicated.
export async function sendScenarioBuilderTurn(
  conversationId: number | null,
  message: string
): Promise<{ conversationId: number; message: KnowledgeBuilderMessage }> {
  return leaderFetch("/llm/scenario-builder-turn", {
    method: "POST",
    body: JSON.stringify({ conversationId, message }),
  });
}

export async function generateScenarioBuilderDraft(conversationId: number): Promise<RoleplayScenario> {
  const data = await leaderFetch<{ roleplay_scenario: RoleplayScenario }>("/llm/scenario-builder-draft", {
    method: "POST",
    body: JSON.stringify({ conversationId }),
  });
  return data.roleplay_scenario;
}

// docs/adr.md ADR-089 — AI Scenario Enhancement
export type RoleplayScenarioSuggestion = {
  customer_personality: string;
  situation_brief: string;
};

export async function suggestRoleplayScenario(payload: {
  title?: string;
  training_type_name?: string | null;
  product_name?: string | null;
  customer_personality?: string | null;
  rough_brief?: string | null;
}): Promise<RoleplayScenarioSuggestion> {
  return leaderFetch<RoleplayScenarioSuggestion>("/llm/roleplay-scenario-suggest", {
    method: "POST",
    body: JSON.stringify(payload),
  });
}

// ROLE-1..10 (docs/prd.md §8.5, docs/adr.md ADR-026). A session snapshots
// its scenario at creation (ADR-026 #9) — read these fields, not a live
// join, when displaying an in-progress or past session.
export type RoleplayMessage = {
  id: number;
  roleplay_session_id: number;
  // ADR-039 #2 — 'coach' is the AI's role in an on_the_spot session; the
  // full-scenario AI stays 'simulated_customer'.
  role: "agent" | "simulated_customer" | "coach";
  content: string;
  created_at: string;
};

export type RoleplaySession = {
  id: number;
  organization_id: number;
  agent_id: number;
  roleplay_scenario_id: number | null;
  // ADR-039 #1 — full_scenario or on_the_spot (Quick Drill is gone).
  mode: "full_scenario" | "on_the_spot";
  // ADR-039 #8 — null for on_the_spot sessions (no scenario to snapshot).
  scenario_title: string | null;
  training_type_name: string | null;
  product_id: number | null;
  customer_personality: string | null;
  difficulty: "easy" | "medium" | "hard" | null;
  language: string;
  situation_brief: string | null;
  status: "active" | "ended" | "abandoned";
  coaching_strengths: string[] | null;
  coaching_improvement_areas: string[] | null;
  coaching_missed_concerns: string[] | null;
  coaching_better_response_example: string | null;
  coaching_recommended_next_step: string | null;
  coaching_score: number | null;
  ended_at: string | null;
  messages?: RoleplayMessage[];
};

export async function listRoleplaySessions(): Promise<Paginated<RoleplaySession>> {
  const data = await leaderFetch<{ roleplay_sessions: Paginated<RoleplaySession> }>("/api/roleplay-sessions");
  return data.roleplay_sessions;
}

// scenarioId is required for the default full_scenario mode and must be
// absent for on_the_spot (the backend 422s a scenario id there). The
// on-the-spot entry point uses createOnTheSpotSession() below instead.
export async function createRoleplaySession(
  scenarioId: number,
  difficulty?: "easy" | "medium" | "hard"
): Promise<RoleplaySession> {
  const data = await leaderFetch<{ roleplay_session: RoleplaySession }>("/api/roleplay-sessions", {
    method: "POST",
    body: JSON.stringify({ roleplay_scenario_id: scenarioId, difficulty, mode: "full_scenario" }),
  });
  return data.roleplay_session;
}

// ADR-039 #1 — one-click On-the-Spot start: no scenario, no difficulty.
// The backend creates an on_the_spot session with null snapshot columns.
export async function createOnTheSpotSession(): Promise<RoleplaySession> {
  const data = await leaderFetch<{ roleplay_session: RoleplaySession }>("/api/roleplay-sessions", {
    method: "POST",
    body: JSON.stringify({ mode: "on_the_spot" }),
  });
  return data.roleplay_session;
}

export async function getRoleplaySession(id: number): Promise<RoleplaySession> {
  const data = await leaderFetch<{ roleplay_session: RoleplaySession }>(`/api/roleplay-sessions/${id}`);
  return data.roleplay_session;
}

// Calls /llm/roleplay-turn (Next.js), not Laravel directly — this is the
// one call that runs grounding + the LLM completion for the simulated
// customer's/coach's reply (ADR-026 #3, ADR-039 #2), unlike every other
// roleplay-* function here which talks straight to Laravel.
export async function sendRoleplayTurn(
  sessionId: number,
  message: string
): Promise<{ agent_message: RoleplayMessage; customer_message: RoleplayMessage }> {
  return leaderFetch<{ agent_message: RoleplayMessage; customer_message: RoleplayMessage }>(
    "/llm/roleplay-turn",
    {
      method: "POST",
      body: JSON.stringify({ sessionId, message }),
    }
  );
}

// Customer/coach speaks first (2026-08-07 UX change) — called once
// automatically right after a session loads with zero messages, not from a
// Send click. For on_the_spot sessions the "customer" is the coach asking
// "what's the situation".
export async function generateRoleplayOpening(sessionId: number): Promise<RoleplayMessage> {
  const data = await leaderFetch<{ customer_message: RoleplayMessage }>("/llm/roleplay-opening", {
    method: "POST",
    body: JSON.stringify({ sessionId }),
  });
  return data.customer_message;
}

// ROLE-7 "end" — only valid on an active session (Laravel 422s otherwise).
export async function endRoleplaySession(sessionId: number): Promise<RoleplaySession> {
  const data = await leaderFetch<{ roleplay_session: RoleplaySession }>(`/api/roleplay-sessions/${sessionId}/end`, {
    method: "POST",
  });
  return data.roleplay_session;
}

// ROLE-7 "restart" — abandons the current session, returns a brand-new one
// (different id) with the same snapshotted config. Only valid on an active
// session.
export async function restartRoleplaySession(sessionId: number): Promise<RoleplaySession> {
  const data = await leaderFetch<{ roleplay_session: RoleplaySession }>(`/api/roleplay-sessions/${sessionId}/restart`, {
    method: "POST",
  });
  return data.roleplay_session;
}

// ROLE-8/9 — calls /llm/roleplay-coaching (Next.js), which generates the
// report AND saves it (PUT .../coaching-report) before returning, so the
// session object returned here already has every coaching_* field filled in.
export async function generateRoleplayCoaching(sessionId: number): Promise<RoleplaySession> {
  const data = await leaderFetch<{ roleplay_session: RoleplaySession }>("/llm/roleplay-coaching", {
    method: "POST",
    body: JSON.stringify({ sessionId }),
  });
  return data.roleplay_session;
}

export async function transcribeShortAudio(blob: Blob, mimeType: string): Promise<string> {
  const extension = mimeType.includes("mp4") ? "mp4" : mimeType.includes("ogg") ? "ogg" : "webm";
  const form = new FormData();
  form.set("audio", blob, `recording.${extension}`);
  const data = await leaderFetch<{ text?: string }>("/llm/transcribe", {
    method: "POST",
    body: form,
  });
  return typeof data?.text === "string" ? data.text.trim() : "";
}

// docs/adr.md ADR-040 #10/#17 — "Analyze a Recording" (On-the-Spot Coach
// only). Fully private to the uploading agent — every function here talks to
// agent-scoped-only Laravel routes, no leader equivalent exists anywhere.
export type ClientProfile = {
  background?: string;
  main_needs?: string;
  budget_context?: string;
  outcome_status?: string;
};

export type PillarScores = {
  discovery?: number;
  presentation?: number;
  objection_handling?: number;
  closing?: number;
};

export type ParsedAnalysisSummary = {
  overall_score?: number;
  pillar_scores?: PillarScores;
  client_profile?: ClientProfile;
  executive_summary?: string;
};

export type RecordingAnalysisMoment = {
  quote: string;
  issue: string;
  score: number;
  suggestion: string;
  better_response_example: string;
  why: string;
  pillar?: string;
  client_context?: string;
};

export type RecordingAnalysisStatus = "uploaded" | "transcribing" | "ready_for_review" | "analyzing" | "completed" | "failed";

export type RecordingAnalysis = {
  id: number;
  organization_id: number;
  agent_id: number;
  label: string | null;
  duration_seconds: number | null;
  status: RecordingAnalysisStatus;
  // Missing on an old backend: callers must fail safe, never assume version 0.
  analysis_version?: number;
  transcript: string | null;
  analysis_summary: string | null;
  analysis_moments: RecordingAnalysisMoment[] | null;
  error_message: string | null;
  created_at: string;
};

export async function listRecordingAnalyses(): Promise<Paginated<RecordingAnalysis>> {
  const data = await leaderFetch<{ recording_analyses: Paginated<RecordingAnalysis> }>("/api/recording-analyses");
  return data.recording_analyses;
}

export async function getRecordingAnalysis(id: number): Promise<RecordingAnalysis> {
  const data = await leaderFetch<{ recording_analysis: RecordingAnalysis }>(`/api/recording-analyses/${id}`);
  return data.recording_analysis;
}

export async function presignRecordingUpload(extension: string): Promise<{ upload_url: string; headers: Record<string, string>; object_key: string }> {
  return leaderFetch("/api/recording-analyses/presign-upload", {
    method: "POST",
    body: JSON.stringify({ extension }),
  });
}

// Browser PUTs straight to R2 with the presigned URL — never through this
// app's own server (ADR-040 #5). Not wrapped in apiFetch/leaderFetch: no
// Sanctum session, no XSRF token, no credentials — a plain signed request.
export async function uploadRecordingToR2(uploadUrl: string, headers: Record<string, string>, file: Blob): Promise<void> {
  const res = await fetch(uploadUrl, { method: "PUT", headers, body: file });
  if (!res.ok) throw new ApiError("The upload failed. Please try again.", res.status);
}

export async function confirmRecordingUpload(input: {
  object_key: string;
  label?: string | null;
  duration_seconds?: number | null;
}): Promise<RecordingAnalysis> {
  const data = await leaderFetch<{ recording_analysis: RecordingAnalysis }>("/api/recording-analyses", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.recording_analysis;
}

export async function updateRecordingTranscript(id: number, transcript: string): Promise<RecordingAnalysis> {
  const data = await leaderFetch<{ recording_analysis: RecordingAnalysis }>(`/api/recording-analyses/${id}`, {
    method: "PUT",
    body: JSON.stringify({ transcript }),
  });
  return data.recording_analysis;
}

export async function deleteRecordingAnalysis(id: number): Promise<void> {
  await apiFetch(`/api/recording-analyses/${id}`, { method: "DELETE" });
}

// Calls /llm/recording-analysis (Next.js) — runs the actual GPT-4o call
// (ADR-040 #8), unlike every other recording-analysis function here which
// talks straight to Laravel.
export async function runRecordingAnalysis(id: number, attempt: AnalysisAttempt): Promise<{ recording_analysis: RecordingAnalysis }> {
  return leaderFetch("/llm/recording-analysis", {
    method: "POST",
    body: JSON.stringify({ recordingAnalysisId: id, ...attempt }),
  });
}
