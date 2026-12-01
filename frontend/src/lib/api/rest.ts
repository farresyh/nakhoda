/**
 * Feature-module API client (leader/roleplay/faraid/platform/support) —
 * docs/adr.md ADR-072. NEVER import this file from AuthContext, root
 * layout.tsx, or any component reachable from a pre-auth page
 * (/signin, /forgot-password, /reset-password) — it carries the full
 * endpoint surface of every feature module and must stay out of the
 * public pre-auth bundle. Auth-only code lives in ./auth + ./client.
 */

import { apiFetch, ApiError, parseErrorResponse } from "./client";
import type { AnalysisAttempt } from "@/lib/roleplay/recordingAnalysisAttempt";

async function leaderFetch<T>(path: string, options: RequestInit = {}): Promise<T> {
  const res = await apiFetch(path, options);
  if (!res.ok) await parseErrorResponse(res);
  // 204 No Content has no body by HTTP spec — fetch() enforces this even if
  // the server tried to write one, so res.json() would throw
  // "Unexpected end of JSON input" here. Every DELETE endpoint in this file
  // returns 204; callers of those never read the resolved value anyway.
  if (res.status === 204) return undefined as T;
  return res.json();
}

// docs/adr.md ADR-030 — present only on a row shared in from another
// organization's knowledge_sharing_group; absent/undefined for own-org rows.
export type SharingGroupOrigin = {
  id: number;
  display_name: string;
};

// PROD-1, PROD-2.
export type Product = {
  id: number;
  organization_id: number;
  name: string;
  provider_reference: string | null;
  product_code: string | null;
  description: string | null;
  effective_date: string | null;
  status: "active" | "inactive";
  organization?: SharingGroupOrigin;
};

export type ProductInput = {
  name: string;
  provider_reference?: string | null;
  product_code?: string | null;
  description?: string | null;
  effective_date?: string | null;
};

// Agent+leader accessible read (bug fix, docs/adr.md ADR-026 — this used to
// call /api/leader/products, which 403s for an agent; the chat scope
// selector and Phase 6's scenario form both need this to actually work).
export async function listProducts(): Promise<Product[]> {
  const data = await leaderFetch<{ products: Product[] }>("/api/products");
  return data.products;
}

export async function createProduct(input: ProductInput): Promise<Product> {
  const data = await leaderFetch<{ product: Product }>("/api/leader/products", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.product;
}

export async function updateProduct(id: number, input: ProductInput): Promise<Product> {
  const data = await leaderFetch<{ product: Product }>(`/api/leader/products/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.product;
}

export async function setProductStatus(id: number, status: "active" | "inactive"): Promise<Product> {
  const data = await leaderFetch<{ product: Product }>(
    `/api/leader/products/${id}/${status === "active" ? "activate" : "deactivate"}`,
    { method: "POST" }
  );
  return data.product;
}

// PROD-3.
export type KnowledgeCategory = {
  id: number;
  organization_id: number;
  name: string;
  description: string | null;
  sort_order: number;
  status: "active" | "inactive";
  organization?: SharingGroupOrigin;
};

export type KnowledgeCategoryInput = {
  name: string;
  description?: string | null;
};

export async function listKnowledgeCategories(): Promise<KnowledgeCategory[]> {
  const data = await leaderFetch<{ knowledge_categories: KnowledgeCategory[] }>(
    "/api/leader/knowledge-categories"
  );
  return data.knowledge_categories;
}

export async function createKnowledgeCategory(input: KnowledgeCategoryInput): Promise<KnowledgeCategory> {
  const data = await leaderFetch<{ knowledge_category: KnowledgeCategory }>(
    "/api/leader/knowledge-categories",
    { method: "POST", body: JSON.stringify(input) }
  );
  return data.knowledge_category;
}

export async function updateKnowledgeCategory(
  id: number,
  input: KnowledgeCategoryInput
): Promise<KnowledgeCategory> {
  const data = await leaderFetch<{ knowledge_category: KnowledgeCategory }>(
    `/api/leader/knowledge-categories/${id}`,
    { method: "PUT", body: JSON.stringify(input) }
  );
  return data.knowledge_category;
}

export async function setKnowledgeCategoryStatus(
  id: number,
  status: "active" | "inactive"
): Promise<KnowledgeCategory> {
  const data = await leaderFetch<{ knowledge_category: KnowledgeCategory }>(
    `/api/leader/knowledge-categories/${id}/${status === "active" ? "activate" : "deactivate"}`,
    { method: "POST" }
  );
  return data.knowledge_category;
}

export async function reorderKnowledgeCategories(orderedIds: number[]): Promise<KnowledgeCategory[]> {
  const data = await leaderFetch<{ knowledge_categories: KnowledgeCategory[] }>(
    "/api/leader/knowledge-categories/reorder",
    { method: "POST", body: JSON.stringify({ ordered_ids: orderedIds }) }
  );
  return data.knowledge_categories;
}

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

// KNOW-1, KNOW-2, KNOW-7. Lifecycle transitions (publish/unpublish/archive/restore) are Task #4.
export type KnowledgeItemStatus = "draft" | "published" | "archived";

export type KnowledgeVersion = {
  id: number;
  knowledge_item_id: number;
  version_number: number;
  approved_content: string;
  language: string;
  tags: string[];
  question_variations: string | null;
  customer_response_example: string | null;
  is_official_fact: boolean;
  creation_method: string;
  // BUILD-4's "leader notes" (docs/adr.md ADR-035 #5) — the AI Knowledge
  // Builder conversation this version was generated from, if any.
  source_conversation_id: number | null;
  effective_date: string | null;
  created_at: string;
};

export type KnowledgeItem = {
  id: number;
  organization_id: number;
  title: string;
  category_id: number | null;
  product_id: number | null;
  source_document_id: number | null;
  status: KnowledgeItemStatus;
  current_version_id: number | null;
  created_at: string;
  updated_at: string;
  category?: KnowledgeCategory | null;
  product?: Product | null;
  current_version?: KnowledgeVersion | null;
  organization?: SharingGroupOrigin;
};

export type KnowledgeItemInput = {
  title: string;
  category_id?: number | null;
  product_id?: number | null;
  approved_content: string;
  language?: string;
  tags?: string[];
  question_variations?: string | null;
  customer_response_example?: string | null;
  is_official_fact?: boolean;
  effective_date?: string | null;
};

export type Paginated<T> = {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
};

export type KnowledgeItemFilters = {
  search?: string;
  status?: KnowledgeItemStatus;
  category_id?: number;
  product_id?: number;
  language?: string;
  source_type?: string;
  source_document_id?: number;
};

export async function listKnowledgeItems(filters: KnowledgeItemFilters = {}): Promise<Paginated<KnowledgeItem>> {
  const query = new URLSearchParams();
  if (filters.search) query.set("search", filters.search);
  if (filters.status) query.set("status", filters.status);
  if (filters.category_id) query.set("category_id", String(filters.category_id));
  if (filters.product_id) query.set("product_id", String(filters.product_id));
  if (filters.language) query.set("language", filters.language);
  if (filters.source_type) query.set("source_type", filters.source_type);
  if (filters.source_document_id) query.set("source_document_id", String(filters.source_document_id));
  const qs = query.toString();
  const data = await leaderFetch<{ knowledge_items: Paginated<KnowledgeItem> }>(
    `/api/leader/knowledge-items${qs ? `?${qs}` : ""}`
  );
  return data.knowledge_items;
}

export async function getKnowledgeItem(
  id: number
): Promise<{
  knowledge_item: KnowledgeItem;
  pending_version: KnowledgeVersion | null;
  latest_version: KnowledgeVersion | null;
}> {
  return leaderFetch(`/api/leader/knowledge-items/${id}`);
}

export async function createKnowledgeItem(input: KnowledgeItemInput): Promise<KnowledgeItem> {
  const data = await leaderFetch<{ knowledge_item: KnowledgeItem }>("/api/leader/knowledge-items", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.knowledge_item;
}

export async function updateKnowledgeItem(
  id: number,
  input: Partial<KnowledgeItemInput>
): Promise<KnowledgeItem> {
  const data = await leaderFetch<{ knowledge_item: KnowledgeItem }>(`/api/leader/knowledge-items/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.knowledge_item;
}

export async function deleteKnowledgeItem(id: number): Promise<void> {
  await leaderFetch(`/api/leader/knowledge-items/${id}`, { method: "DELETE" });
}

// Lifecycle (ADR-021): create/open/edit/archive/publish/unpublish/restore/delete — no "duplicate".
async function lifecycleAction(id: number, action: string, method: "POST" | "DELETE" = "POST"): Promise<KnowledgeItem> {
  const data = await leaderFetch<{ knowledge_item: KnowledgeItem }>(
    `/api/leader/knowledge-items/${id}/${action}`,
    { method }
  );
  return data.knowledge_item;
}

export const publishKnowledgeItem = (id: number) => lifecycleAction(id, "publish");
export const unpublishKnowledgeItem = (id: number) => lifecycleAction(id, "unpublish");
export const archiveKnowledgeItem = (id: number) => lifecycleAction(id, "archive");
export const restoreKnowledgeItem = (id: number) => lifecycleAction(id, "restore");
export const discardPendingVersion = (id: number) => lifecycleAction(id, "pending-version", "DELETE");

// KNOW-9: version history, state computed server-side (never stored — ADR-021 #1).
export type KnowledgeVersionState = "current" | "pending" | "superseded" | "draft";
export type KnowledgeVersionWithState = KnowledgeVersion & { state: KnowledgeVersionState };

export async function listKnowledgeItemVersions(id: number): Promise<KnowledgeVersionWithState[]> {
  const data = await leaderFetch<{ versions: KnowledgeVersionWithState[] }>(
    `/api/leader/knowledge-items/${id}/versions`
  );
  return data.versions;
}

// DOC-9 + the one new DOC-5 action (docs/adr.md ADR-022 #4).
export type SimilarKnowledgeItem = KnowledgeItem & { score: number };

export async function getSimilarKnowledgeItems(id: number): Promise<SimilarKnowledgeItem[]> {
  const data = await leaderFetch<{ similar_items: SimilarKnowledgeItem[] }>(`/api/leader/knowledge-items/${id}/similar`);
  return data.similar_items;
}

export async function mergeKnowledgeItemInto(id: number, targetId: number): Promise<KnowledgeItem> {
  const data = await leaderFetch<{ knowledge_item: KnowledgeItem }>(
    `/api/leader/knowledge-items/${id}/merge-into/${targetId}`,
    { method: "POST" }
  );
  return data.knowledge_item;
}

// DOC-1..DOC-3, DOC-8 (docs/prd.md §8.8, docs/adr.md ADR-022, ADR-090).
export type SourceDocumentStatus = "pending" | "processing" | "extracted" | "completed" | "failed";

export type SourceDocument = {
  id: number;
  organization_id: number;
  source_type: "upload" | "paste";
  original_filename: string | null;
  mime_type: string | null;
  size: number | null;
  status: SourceDocumentStatus;
  error_message: string | null;
  created_at: string;
  updated_at: string;
  knowledge_item?: KnowledgeItem | null;
  knowledge_items_count?: number;
  knowledge_items?: Array<{ id: number; title: string; status: string }>;
};

export async function listSourceDocuments(): Promise<Paginated<SourceDocument>> {
  const data = await leaderFetch<{ source_documents: Paginated<SourceDocument> }>("/api/leader/source-documents");
  return data.source_documents;
}

export async function uploadSourceDocument(file: File): Promise<SourceDocument> {
  const formData = new FormData();
  formData.append("file", file);
  const data = await leaderFetch<{ source_document: SourceDocument }>("/api/leader/source-documents/upload", {
    method: "POST",
    body: formData,
  });
  return data.source_document;
}

export async function pasteSourceDocument(text: string, label?: string): Promise<SourceDocument> {
  const data = await leaderFetch<{ source_document: SourceDocument }>("/api/leader/source-documents/paste", {
    method: "POST",
    body: JSON.stringify({ text, label: label || undefined }),
  });
  return data.source_document;
}

export async function retrySourceDocument(id: number): Promise<SourceDocument> {
  const data = await leaderFetch<{ source_document: SourceDocument }>(`/api/leader/source-documents/${id}/retry`, {
    method: "POST",
  });
  return data.source_document;
}

// The one Next.js-side call in this file (docs/adr.md ADR-004/ADR-022 #5) —
// everything else here talks to Laravel via the /api/* proxy. Deliberately
// tolerant of failure: the raw-text draft from Tier 1 already stands on its
// own (ADR-022 #3), so a failed suggestion is not surfaced as a hard error to
// the caller, just a false return.
export async function triggerIngestionSuggestion(sourceDocumentId: number): Promise<boolean> {
  const res = await fetch("/llm/ingestion-suggest", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    credentials: "include",
    body: JSON.stringify({ sourceDocumentId }),
  });
  return res.ok;
}

// CONV-2/3/7 (docs/prd.md §8.4, docs/adr.md ADR-023 #13 slice 5).
export type MessageFeedbackType = "helpful" | "not_helpful" | "incorrect";

export type ConversationMessage = {
  id: number;
  role: "agent" | "assistant";
  content: string | null;
  response_status: string | null;
  // docs/adr.md ADR-080 #2 — only meaningful when response_status='disambiguation'.
  disambiguation_options: { id: number; knowledge_version_id: number; chunk_source_field: string; chunk_index: number; label: string }[] | null;
  // docs/adr.md ADR-087 #1 — only meaningful when response_status='web_search_answered'.
  web_search_sources: { title: string; url: string }[] | null;
  created_at: string;
  feedback: { feedback_type: MessageFeedbackType } | null;
};

export type Conversation = {
  id: number;
  agent_id: number;
  title: string | null;
  // docs/adr.md ADR-035 #5 / ADR-071 — 'knowledge_assistant' for every
  // ordinary agent chat; 'knowledge_builder'/'scenario_builder' are the two
  // Builder modes, leader-only.
  mode: "knowledge_assistant" | "knowledge_builder" | "scenario_builder";
  messages_count?: number;
  review_state: "pending" | "reviewed" | null;
  // UQ-12 (docs/adr.md ADR-024 #5/#8) — the most recently *resolved*
  // unanswered question tied to this conversation, if any; null while
  // still pending or if none was ever asked here.
  resolved_question: { id: number; status: UnansweredQuestionStatus } | null;
  // ADR-074 #7 — first ~60 chars of the leader's own first message, only
  // populated for mode=knowledge_builder/scenario_builder rows; null for
  // knowledge_assistant (which has a real `title` instead).
  builder_label: string | null;
  created_at: string;
  updated_at: string;
};

export type ConversationWithMessages = Conversation & { messages: ConversationMessage[] };

// ADR-074 #5 — `mode` defaults to ['knowledge_assistant'] server-side when
// omitted, so every existing caller (`/chat/history`) is unaffected by
// this param's addition.
export async function listConversations(search?: string, mode?: string[]): Promise<Paginated<Conversation>> {
  const params = new URLSearchParams();
  if (search) params.set("search", search);
  mode?.forEach((m) => params.append("mode[]", m));
  const query = params.toString() ? `?${params.toString()}` : "";
  const data = await leaderFetch<{ conversations: Paginated<Conversation> }>(`/api/conversations${query}`);
  return data.conversations;
}

export async function getConversation(id: number): Promise<ConversationWithMessages> {
  const data = await leaderFetch<{ conversation: ConversationWithMessages }>(`/api/conversations/${id}`);
  return data.conversation;
}

export async function renameConversation(id: number, title: string): Promise<Conversation> {
  const data = await leaderFetch<{ conversation: Conversation }>(`/api/conversations/${id}`, {
    method: "PUT",
    body: JSON.stringify({ title }),
  });
  return data.conversation;
}

export async function deleteConversation(id: number): Promise<void> {
  await leaderFetch(`/api/conversations/${id}`, { method: "DELETE" });
}

// CONV-4/5/6 — one feedback row per message (upserted server-side).
export async function submitMessageFeedback(messageId: number, feedbackType: MessageFeedbackType, reason?: string): Promise<void> {
  await leaderFetch(`/api/messages/${messageId}/feedback`, {
    method: "POST",
    body: JSON.stringify({ feedback_type: feedbackType, reason }),
  });
}

// Phase 5 (docs/prd.md §8.10, docs/adr.md ADR-024). USER-1..USER-5's
// AgentController gained `leaders()` alongside this phase — the assign
// dropdown's data source (UQ-5).
export type TeamLeader = { id: number; name: string; email: string };

export async function listLeaders(): Promise<TeamLeader[]> {
  const data = await leaderFetch<{ leaders: TeamLeader[] }>("/api/leader/leaders");
  return data.leaders;
}

// USER-1..5 (docs/prd.md §8.12, docs/adr.md ADR-028 #10/#12) — Agent
// Management. Backend (AgentController) has existed since Phase 1; this is
// Phase 7's frontend-only build. Summary counts are enriched onto the
// existing index() response, not a separate endpoint.
export type Agent = {
  id: number;
  organization_id: number;
  name: string;
  email: string;
  role: "agent";
  status: "active" | "inactive";
  conversations_count: number;
  ended_roleplay_sessions_count: number;
  unanswered_questions_submitted_count: number;
  roleplay_avg_score: string | null;
};

export type AgentInput = {
  name: string;
  email: string;
};

export async function listAgents(): Promise<Agent[]> {
  const data = await leaderFetch<{ agents: Agent[] }>("/api/leader/agents");
  return data.agents;
}

export async function createAgent(input: AgentInput): Promise<{ agent: Agent; temporary_password: string }> {
  return leaderFetch<{ agent: Agent; temporary_password: string }>("/api/leader/agents", {
    method: "POST",
    body: JSON.stringify(input),
  });
}

export async function updateAgent(id: number, input: AgentInput): Promise<Agent> {
  const data = await leaderFetch<{ agent: Agent }>(`/api/leader/agents/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.agent;
}

export async function setAgentStatus(id: number, status: "active" | "inactive"): Promise<Agent> {
  const data = await leaderFetch<{ agent: Agent }>(
    `/api/leader/agents/${id}/${status === "active" ? "reactivate" : "deactivate"}`,
    { method: "POST" }
  );
  return data.agent;
}

// docs/adr.md ADR-065 #5 — leader resets an own-org agent's password; the
// temp password is returned once for the confirmation modal (fail-safe #7).
export async function resetAgentPassword(id: number): Promise<{ agent: Agent; temporary_password: string }> {
  return leaderFetch<{ agent: Agent; temporary_password: string }>(`/api/leader/agents/${id}/reset-password`, {
    method: "POST",
  });
}

// DASH-1..4 (docs/prd.md §8.1, docs/adr.md ADR-028 #14..16, #21). Fetch-on-
// load only, no polling — the page's refresh button just calls this again.
export type LeaderDashboardCounts = {
  active_agents: number;
  published_knowledge: number;
  draft_knowledge: number;
  pending_unanswered_questions: number;
  total_conversations: number;
  completed_roleplay_sessions: number;
};

export type DashboardUnansweredQuestion = UnansweredQuestionSummary;

export type LeaderDashboard = {
  counts: LeaderDashboardCounts;
  recent_unanswered_questions: DashboardUnansweredQuestion[];
  recent_knowledge_items: KnowledgeItem[];
  conversations_per_day: { date: string; count: number }[];
  category_breakdown: { category_id: number; category_name: string; count: number }[];
};

export async function getLeaderDashboard(): Promise<LeaderDashboard> {
  return leaderFetch<LeaderDashboard>("/api/leader/dashboard");
}

// HOME-3..6 (docs/prd.md §8.13, docs/adr.md ADR-028 #17..20). Narrower,
// dashboard-specific shapes — the backend returns plain
// Conversation/RoleplaySession rows here (no review_state/resolved_question
// derivation, unlike ConversationController::index()), so this
// deliberately doesn't reuse those richer types.
export type DashboardRecentConversation = {
  id: number;
  title: string | null;
  created_at: string;
};

export type DashboardRecentRoleplaySession = {
  id: number;
  // ADR-039 #8 — null for on_the_spot sessions.
  scenario_title: string | null;
  status: "active" | "ended" | "abandoned";
  coaching_score: number | null;
  created_at: string;
};

export type AgentDashboard = {
  recent_conversations: DashboardRecentConversation[];
  recent_roleplay_sessions: DashboardRecentRoleplaySession[];
  pending_questions_count: number;
  unread_notifications_count: number;
  quick_start_prompts: string[] | null;
};

export async function getAgentDashboard(): Promise<AgentDashboard> {
  return leaderFetch<AgentDashboard>("/api/dashboard");
}

export type UnansweredQuestionStatus =
  | "pending_review"
  | "in_review"
  | "draft_prepared"
  | "published_as_knowledge"
  | "resolved_without_knowledge"
  | "rejected";

// The eager-loaded assignedTo()/resolvedBy() relations serialize under the
// same key as their raw FK column (assigned_to/resolved_by) — same
// collision KnowledgeItemController::show()'s createdBy()/created_by
// already has — so these endpoints return the User object under that key,
// never the bare int.
export type UnansweredQuestionSummary = {
  id: number;
  agent_id: number;
  question_text: string;
  scope: "all" | "general" | "product" | null;
  product_id: number | null;
  category_id: number | null;
  status: UnansweredQuestionStatus;
  similar_question_count: number;
  best_match_id: number | null;
  best_match_similarity: number | null;
  merged_into_id: number | null;
  created_at: string;
  updated_at: string;
  agent: { id: number; name: string } | null;
  product: Product | null;
  category: KnowledgeCategory | null;
  assigned_to: TeamLeader | null;
};

export type UnansweredQuestionDetail = UnansweredQuestionSummary & {
  conversation_id: number | null;
  message_id: number | null;
  knowledge_item_id: number | null;
  resolution_answer_text: string | null;
  missing_context: string | null;
  // docs/adr.md ADR-080 #4 — informational only, set when the agent
  // recovered via a disambiguation pick (ADR-080 #3); doesn't affect `status`.
  agent_selected_chunk_label: string | null;
  agent_selected_at: string | null;
  // docs/adr.md ADR-087 #4 — draft answer from OpenAI web search for leader review.
  web_search_query: string | null;
  web_draft_answer: string | null;
  web_search_sources: { title: string; url: string }[] | null;
  resolved_at: string | null;
  resolved_by: TeamLeader | null;
  best_match: { id: number; question_text: string; status: UnansweredQuestionStatus } | null;
  merged_into: { id: number; question_text: string } | null;
  merged_questions: { id: number; question_text: string; agent_id: number; created_at: string }[];
  knowledge_item: { id: number; title: string; status: string } | null;
  conversation: { id: number; messages: ConversationMessage[] } | null;
};

// UQ-12 — the agent-facing counterpart, strict per-agent ownership
// (backend: UnansweredQuestionController::showOwn()), not the leader's
// org-wide detail shape.
export type OwnUnansweredQuestion = {
  id: number;
  question_text: string;
  status: UnansweredQuestionStatus;
  resolution_answer_text: string | null;
  missing_context: string | null;
  resolved_at: string | null;
  knowledge_item: { id: number; title: string; current_version: { approved_content: string } | null } | null;
};

export async function getOwnUnansweredQuestion(id: number): Promise<OwnUnansweredQuestion> {
  const data = await leaderFetch<{ unanswered_question: OwnUnansweredQuestion }>(`/api/unanswered-questions/${id}`);
  return data.unanswered_question;
}

export type UnansweredQuestionFilters = {
  search?: string;
  status?: UnansweredQuestionStatus;
  // The review screen's All/Pending/Resolved tabs — a coarser grouping
  // than the 6-value status enum (server-side in UnansweredQuestionController::index()).
  group?: "pending" | "resolved";
  product_id?: number;
  category_id?: number;
  sort?: string;
};

export type UnansweredQuestionCounts = { total: number; pending: number; resolved: number };

export async function listUnansweredQuestions(
  filters: UnansweredQuestionFilters = {}
): Promise<{ questions: Paginated<UnansweredQuestionSummary>; counts: UnansweredQuestionCounts }> {
  const query = new URLSearchParams();
  if (filters.search) query.set("search", filters.search);
  if (filters.status) query.set("status", filters.status);
  if (filters.group) query.set("group", filters.group);
  if (filters.product_id) query.set("product_id", String(filters.product_id));
  if (filters.category_id) query.set("category_id", String(filters.category_id));
  if (filters.sort) query.set("sort", filters.sort);
  const qs = query.toString();
  const data = await leaderFetch<{
    unanswered_questions: Paginated<UnansweredQuestionSummary>;
    counts: UnansweredQuestionCounts;
  }>(`/api/leader/unanswered-questions${qs ? `?${qs}` : ""}`);
  return { questions: data.unanswered_questions, counts: data.counts };
}

export async function getUnansweredQuestion(id: number): Promise<UnansweredQuestionDetail> {
  const data = await leaderFetch<{ unanswered_question: UnansweredQuestionDetail }>(
    `/api/leader/unanswered-questions/${id}`
  );
  return data.unanswered_question;
}

export async function assignUnansweredQuestion(
  id: number,
  assignedTo: number | null
): Promise<UnansweredQuestionSummary> {
  const data = await leaderFetch<{ unanswered_question: UnansweredQuestionSummary }>(
    `/api/leader/unanswered-questions/${id}/assign`,
    { method: "PUT", body: JSON.stringify({ assigned_to: assignedTo }) }
  );
  return data.unanswered_question;
}

export async function mergeUnansweredQuestionInto(id: number, targetId: number): Promise<UnansweredQuestionSummary> {
  const data = await leaderFetch<{ unanswered_question: UnansweredQuestionSummary }>(
    `/api/leader/unanswered-questions/${id}/merge-into/${targetId}`,
    { method: "POST" }
  );
  return data.unanswered_question;
}

export async function rejectUnansweredQuestion(id: number): Promise<UnansweredQuestionSummary> {
  const data = await leaderFetch<{ unanswered_question: UnansweredQuestionSummary }>(
    `/api/leader/unanswered-questions/${id}/reject`,
    { method: "POST" }
  );
  return data.unanswered_question;
}

// UQ-7..10 — mutually exclusive resolution paths. "direct" (UQ-8, ADR-014)
// never touches the Knowledge Library; "publish" (UQ-9/10) creates +
// immediately publishes a knowledge item, confirm_pii_removed enforced
// server-side too (not just a disabled button).
export type ResolveQuestionInput =
  | { mode: "direct"; resolution_answer_text: string }
  | {
      mode: "publish";
      title: string;
      category_id?: number | null;
      product_id?: number | null;
      approved_content: string;
      language?: string;
      tags?: string[];
      question_variations?: string | null;
      customer_response_example?: string | null;
      is_official_fact?: boolean;
      effective_date?: string | null;
      confirm_pii_removed: boolean;
    };

export async function resolveUnansweredQuestion(
  id: number,
  input: ResolveQuestionInput
): Promise<UnansweredQuestionDetail> {
  const data = await leaderFetch<{ unanswered_question: UnansweredQuestionDetail }>(
    `/api/leader/unanswered-questions/${id}/resolve`,
    { method: "POST", body: JSON.stringify(input) }
  );
  return data.unanswered_question;
}

// Notification infra minimum (docs/adr.md ADR-016, ADR-024 #7/#9). `type`
// is a plain string server-side (not a closed enum) — Phase 8 is expected
// to add more event types onto this same table.
export type NotificationItem = {
  id: number;
  type: string;
  title: string;
  body: string | null;
  link: string | null;
  read_at: string | null;
  created_at: string;
};

export async function listNotifications(): Promise<{ notifications: NotificationItem[]; unread_count: number }> {
  return leaderFetch("/api/notifications");
}

export async function markNotificationRead(id: number): Promise<void> {
  await leaderFetch(`/api/notifications/${id}/read`, { method: "PUT" });
}

// NOTI-5 (docs/adr.md ADR-035 #4).
export async function markAllNotificationsRead(): Promise<void> {
  await leaderFetch("/api/notifications/read-all", { method: "PUT" });
}

// BUILD-1..9 (docs/prd.md §8.9, docs/adr.md ADR-035 #5) — AI Knowledge
// Builder. Reuses `messages`' shape (role/content/response_status), the
// conversation itself is `mode='knowledge_builder'`.
export type KnowledgeBuilderMessage = {
  id: number;
  role: "agent" | "assistant";
  content: string | null;
  response_status: string | null;
  created_at: string;
};

export async function sendKnowledgeBuilderTurn(
  conversationId: number | null,
  message: string
): Promise<{ conversationId: number; message: KnowledgeBuilderMessage }> {
  return leaderFetch("/llm/knowledge-builder-turn", {
    method: "POST",
    body: JSON.stringify({ conversationId, message }),
  });
}

export async function generateKnowledgeBuilderDraft(conversationId: number): Promise<KnowledgeItem> {
  const data = await leaderFetch<{ knowledge_item: KnowledgeItem }>("/llm/knowledge-builder-draft", {
    method: "POST",
    body: JSON.stringify({ conversationId }),
  });
  return data.knowledge_item;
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

// BUILD-6 — regenerate one field on the existing Knowledge Library edit
// page. `currentDraft` is whatever partial context is useful for staying
// consistent (title/approved_content/etc, leader's own current edits).
// AUDIT-8 (docs/prd.md §8.14, docs/adr.md ADR-035 #6). auditable is
// whatever the polymorphic target's own JSON shape is (KnowledgeItem/
// AnswerFeedback/UnansweredQuestion today) — read loosely, a specific
// display label is derived client-side from whichever fields exist.
export type AuditLogEntry = {
  id: number;
  action: string;
  auditable_type: string;
  auditable_id: number;
  metadata: Record<string, unknown> | null;
  created_at: string;
  user: { id: number; name: string } | null;
  auditable: Record<string, unknown> | null;
};

export type AuditLogFilters = {
  actions: string[];
  entity_types: { value: string; label: string }[];
};

export async function getAuditLog(params: {
  page?: number;
  action?: string;
  entity_type?: string;
  user_id?: number;
  from?: string;
  to?: string;
}): Promise<{ audit_logs: Paginated<AuditLogEntry>; filters: AuditLogFilters }> {
  const query = new URLSearchParams();
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== "") query.set(key, String(value));
  });
  const qs = query.toString();
  return leaderFetch(`/api/leader/audit-log${qs ? `?${qs}` : ""}`);
}

export async function regenerateKnowledgeField(
  field: string,
  currentDraft: Record<string, unknown>
): Promise<string> {
  const data = await leaderFetch<{ value: string }>("/llm/knowledge-builder-regenerate", {
    method: "POST",
    body: JSON.stringify({ field, currentDraft }),
  });
  return data.value;
}

// CHAT-14 (docs/adr.md ADR-023 #11) + ADR-035 #3 — everything an agent
// needs to read out of system_settings. null fields mean the org hasn't
// customized them, callers fall back to a platform-default string, never a
// hardcoded org-specific one.
export type AgentFacingSettings = {
  compliance_reminder_text: string | null;
  welcome_message: string | null;
  fallback_message: string | null;
  enabled_languages: string[] | null;
  enable_web_search_fallback: boolean;
};

export async function getAgentFacingSettings(): Promise<AgentFacingSettings> {
  return leaderFetch<AgentFacingSettings>("/api/system-settings");
}

export async function getComplianceReminder(): Promise<string | null> {
  const data = await getAgentFacingSettings();
  return data.compliance_reminder_text;
}

// AUDIT-4 (docs/prd.md §8.14, docs/adr.md ADR-035 #1/#3) — leader-only.
// BYOK keys are write-only (never echoed back once saved) — GET only ever
// reports whether a key is configured.
export type LlmMode = "platform" | "byok";

export type LeaderSettings = {
  organization: {
    display_name: string;
    llm_mode: LlmMode;
    byok_deepseek_key_configured: boolean;
    byok_openai_key_configured: boolean;
    // docs/adr.md ADR-042 — supersedes ADR-040 #2's Groq pick, same toggle.
    byok_deepinfra_key_configured: boolean;
  };
  system_settings: {
    compliance_reminder_text: string | null;
    welcome_message: string | null;
    fallback_message: string | null;
    enabled_languages: string[] | null;
    enable_web_search_fallback: boolean;
  };
};

export type LeaderSettingsInput = Partial<{
  display_name: string;
  llm_mode: LlmMode;
  byok_deepseek_api_key: string | null;
  byok_openai_api_key: string | null;
  // docs/adr.md ADR-042 — supersedes ADR-040 #2's Groq pick, same toggle.
  byok_deepinfra_api_key: string | null;
  compliance_reminder_text: string | null;
  welcome_message: string | null;
  fallback_message: string | null;
  enabled_languages: string[] | null;
  enable_web_search_fallback: boolean;
}>;

export async function getLeaderSettings(): Promise<LeaderSettings> {
  return leaderFetch<LeaderSettings>("/api/leader/settings");
}

export async function updateLeaderSettings(input: LeaderSettingsInput): Promise<LeaderSettings> {
  return leaderFetch<LeaderSettings>("/api/leader/settings", {
    method: "PUT",
    body: JSON.stringify(input),
  });
}

// DASH-5/CONV-6 "Reported Answers" (docs/prd.md §8.1/§8.4, docs/adr.md
// ADR-028 #4..9). Only feedback_type='incorrect' rows are ever reachable
// through these endpoints.
export type AnswerFeedbackReviewStatus = "pending" | "reviewed";

export type AnswerFeedbackSummary = {
  id: number;
  message_id: number;
  agent_id: number;
  feedback_type: "incorrect";
  reason: string | null;
  review_status: AnswerFeedbackReviewStatus;
  reviewed_at: string | null;
  // ADR-028 #7 — optional leader-authored note, never shown to the agent
  // whose flagged message this is (leader-only detail/list surfaces only).
  internal_note: string | null;
  created_at: string;
  agent: { id: number; name: string } | null;
  // Collides with the raw reviewed_by FK column once the reviewedBy
  // relation is eager-loaded (same pattern as UnansweredQuestion's
  // resolvedBy) — null until reviewed, then the reviewer's user object.
  reviewed_by: { id: number; name: string } | null;
  message: { id: number; content: string | null; role: "agent" | "assistant" } | null;
};

export type AnswerFeedbackThreadMessage = {
  id: number;
  role: "agent" | "assistant";
  content: string | null;
  created_at: string;
};

export type AnswerFeedbackSource = {
  id: number;
  chunk_source_field: string;
  similarity_score: number;
  knowledge_version: {
    id: number;
    knowledge_item: { id: number; title: string; status: string } | null;
  } | null;
};

export type AnswerFeedbackDetail = Omit<AnswerFeedbackSummary, "message"> & {
  message: {
    id: number;
    content: string | null;
    role: "agent" | "assistant";
    conversation: { id: number; messages: AnswerFeedbackThreadMessage[] };
    sources: AnswerFeedbackSource[];
  };
};

export type AnswerFeedbackCounts = { total: number; pending: number; reviewed: number };

export async function listAnswerFeedback(
  status?: AnswerFeedbackReviewStatus
): Promise<{ answer_feedback: Paginated<AnswerFeedbackSummary>; counts: AnswerFeedbackCounts }> {
  const query = status ? `?status=${status}` : "";
  return leaderFetch(`/api/leader/answer-feedback${query}`);
}

export async function getAnswerFeedback(id: number): Promise<AnswerFeedbackDetail> {
  const data = await leaderFetch<{ answer_feedback: AnswerFeedbackDetail }>(`/api/leader/answer-feedback/${id}`);
  return data.answer_feedback;
}

export async function markAnswerFeedbackReviewed(id: number, internalNote?: string): Promise<AnswerFeedbackSummary> {
  const data = await leaderFetch<{ answer_feedback: AnswerFeedbackSummary }>(`/api/leader/answer-feedback/${id}`, {
    method: "PUT",
    body: JSON.stringify({ internal_note: internalNote || undefined }),
  });
  return data.answer_feedback;
}

// docs/adr.md ADR-029/ADR-032 — leader-only, the full picture (exact
// numbers) behind the plain ok/warning/blocked status agents see.
export type UsagePoolStatus = "ok" | "warning" | "blocked";

// Every active user in the org, not just agents — chat/roleplay have no
// role restriction, so a leader's own usage counts against the same pool
// and must show up here too (docs/adr.md ADR-032, post-close fix).
export type UsagePoolUserUsage = { agent_id: number; name: string; role: "agent" | "leader"; used: number };

export type UsagePool = {
  pool: "chat" | "roleplay";
  used: number;
  // docs/adr.md ADR-044 #11 / ADR-065 #12 — null = "Unlimited" (tier
  // custom's quota columns are null, not a sentinel number). The legacy
  // 99999 sentinel (ADR-032 #6, demo/dev seeding) is handled separately in
  // UsageManager — don't collapse the two in the UI.
  limit: number | null;
  status: UsagePoolStatus;
  users: UsagePoolUserUsage[];
};

export type LeaderUsage = {
  tier: "1" | "2" | "3" | "custom";
  bypassed: boolean;
  reset_at: string;
  pools: { chat: UsagePool; roleplay: UsagePool };
};

export async function getLeaderUsage(): Promise<LeaderUsage> {
  return leaderFetch<LeaderUsage>("/api/leader/usage");
}

export type CategorySuggestion = { category_id: number | null; category_name: string | null };

/**
 * POST /llm/category-suggest (docs/adr.md ADR-036 #4) — suggests a
 * knowledge category for a leader-authored knowledge item based on its
 * title and content.
 */
export async function suggestCategory(title: string, approved_content: string): Promise<CategorySuggestion> {
  const res = await fetch("/llm/category-suggest", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    credentials: "include",
    body: JSON.stringify({ title, approved_content }),
  });
  if (!res.ok) {
    // Fail gracefully — the leader can always pick a category manually.
    return { category_id: null, category_name: null };
  }
  return res.json();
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

// docs/adr.md ADR-044 — /api/platform/* (EnsurePlatformAdmin, backend).
// leaderFetch is just a generic authenticated-JSON-fetch helper despite the
// name (nothing leader-specific in its implementation) — reused as-is
// rather than adding an identical platformFetch wrapper.
export type PlatformOrganization = {
  id: number;
  name: string;
  code: string;
  vertical: string;
  status: "active" | "inactive";
  tier: "1" | "2" | "3" | "custom";
  subscription_status: "trial" | "active" | "overdue" | "cancelled";
  trial_ends_at: string | null;
  knowledge_sharing_group_id: number | null;
  enabled_modules: string[] | null;
  created_at: string;
};

export type CreatePlatformOrganizationInput = {
  name: string;
  code: string;
  leader_name: string;
  leader_email: string;
  // docs/adr.md ADR-065 #10 — trial (legacy, default) vs paid ("Bayar
  // Terus"). Paid requires the payment fields below; trial requires
  // trial_duration_days.
  billing_mode: "trial" | "paid";
  trial_duration_days?: 7 | 14;
  period_start?: string;
  period_end?: string;
  amount?: number | null;
  tier_at_payment?: "1" | "2" | "3" | "custom";
};

export type PlatformOrgUser = {
  id: number;
  name: string;
  email: string;
  role: "leader" | "agent";
  status: "active" | "inactive";
  must_change_password: boolean;
};

export type SubscriptionPayment = {
  id: number;
  period_start: string;
  period_end: string;
  amount: string | null;
  receipt_path: string | null;
  tier_at_payment: "1" | "2" | "3" | "custom";
  recorded_by: number | null;
  recorded_by_user?: { id: number; name: string } | null;
  created_at: string;
};

export type RecordSubscriptionPaymentInput = {
  period_start: string;
  period_end: string;
  amount?: number | null;
  receipt_path?: string | null;
  tier_at_payment: "1" | "2" | "3" | "custom";
};

export async function listPlatformOrganizations(): Promise<PlatformOrganization[]> {
  const data = await leaderFetch<{ organizations: PlatformOrganization[] }>("/api/platform/organizations");
  return data.organizations;
}

export async function createPlatformOrganization(
  input: CreatePlatformOrganizationInput
): Promise<{ organization: PlatformOrganization; leader: { id: number; name: string; email: string }; temporary_password: string }> {
  return leaderFetch("/api/platform/organizations", {
    method: "POST",
    body: JSON.stringify(input),
  });
}

export async function getPlatformOrganization(id: number): Promise<PlatformOrganization> {
  const data = await leaderFetch<{ organization: PlatformOrganization }>(`/api/platform/organizations/${id}`);
  return data.organization;
}

// docs/adr.md ADR-065 #5 — the org-detail page's roster, so the platform
// admin can pick who to reset.
export async function listPlatformOrgUsers(id: number): Promise<PlatformOrgUser[]> {
  const data = await leaderFetch<{ users: PlatformOrgUser[] }>(`/api/platform/organizations/${id}/users`);
  return data.users;
}

export async function resetPlatformUserPassword(id: number): Promise<{ user: PlatformOrgUser; temporary_password: string }> {
  return leaderFetch<{ user: PlatformOrgUser; temporary_password: string }>(`/api/platform/users/${id}/reset-password`, {
    method: "POST",
  });
}

export async function suspendPlatformOrganization(id: number): Promise<PlatformOrganization> {
  const data = await leaderFetch<{ organization: PlatformOrganization }>(`/api/platform/organizations/${id}/suspend`, {
    method: "POST",
  });
  return data.organization;
}

export async function reactivatePlatformOrganization(id: number): Promise<PlatformOrganization> {
  const data = await leaderFetch<{ organization: PlatformOrganization }>(
    `/api/platform/organizations/${id}/reactivate`,
    { method: "POST" }
  );
  return data.organization;
}

export async function listSubscriptionPayments(organizationId: number): Promise<SubscriptionPayment[]> {
  const data = await leaderFetch<{ subscription_payments: SubscriptionPayment[] }>(
    `/api/platform/organizations/${organizationId}/subscription-payments`
  );
  return data.subscription_payments;
}

export async function presignReceiptUpload(
  organizationId: number,
  extension: string
): Promise<{ upload_url: string; headers: Record<string, string>; receipt_path: string }> {
  return leaderFetch(`/api/platform/organizations/${organizationId}/subscription-payments/presign-receipt`, {
    method: "POST",
    body: JSON.stringify({ extension }),
  });
}

// Browser PUTs straight to R2 — same reasoning as uploadRecordingToR2
// (ADR-040 #5): no Sanctum session, no XSRF token, a plain signed request.
export async function uploadReceiptToR2(uploadUrl: string, headers: Record<string, string>, file: Blob): Promise<void> {
  const res = await fetch(uploadUrl, { method: "PUT", headers, body: file });
  if (!res.ok) throw new ApiError("The receipt upload failed. Please try again.", res.status);
}

export async function getReceiptDownloadUrl(organizationId: number, paymentId: number): Promise<string> {
  const data = await leaderFetch<{ url: string }>(
    `/api/platform/organizations/${organizationId}/subscription-payments/${paymentId}/download-receipt`
  );
  return data.url;
}

export async function recordSubscriptionPayment(
  organizationId: number,
  input: RecordSubscriptionPaymentInput
): Promise<SubscriptionPayment> {
  const data = await leaderFetch<{ subscription_payment: SubscriptionPayment }>(
    `/api/platform/organizations/${organizationId}/subscription-payments`,
    { method: "POST", body: JSON.stringify(input) }
  );
  return data.subscription_payment;
}

// docs/adr.md ADR-045 — group entity CRUD; PlatformOrganizationDetailClient
// calls assignSharingGroup separately (the one actual-assign call site, #1).
export type PlatformSharingGroupOrganization = { id: number; name: string; code: string };

export type PlatformSharingGroup = {
  id: number;
  name: string;
  organizations: PlatformSharingGroupOrganization[];
  created_at: string;
};

export async function listSharingGroups(): Promise<PlatformSharingGroup[]> {
  const data = await leaderFetch<{ sharing_groups: PlatformSharingGroup[] }>("/api/platform/sharing-groups");
  return data.sharing_groups;
}

export async function createSharingGroup(name: string): Promise<PlatformSharingGroup> {
  const data = await leaderFetch<{ sharing_group: PlatformSharingGroup }>("/api/platform/sharing-groups", {
    method: "POST",
    body: JSON.stringify({ name }),
  });
  return data.sharing_group;
}

export async function renameSharingGroup(id: number, name: string): Promise<PlatformSharingGroup> {
  const data = await leaderFetch<{ sharing_group: PlatformSharingGroup }>(`/api/platform/sharing-groups/${id}`, {
    method: "PUT",
    body: JSON.stringify({ name }),
  });
  return data.sharing_group;
}

export async function deleteSharingGroup(
  id: number
): Promise<{ detached_organizations: PlatformSharingGroupOrganization[] }> {
  return leaderFetch(`/api/platform/sharing-groups/${id}`, { method: "DELETE" });
}

export async function assignSharingGroup(
  organizationId: number,
  knowledgeSharingGroupId: number | null
): Promise<PlatformOrganization> {
  const data = await leaderFetch<{ organization: PlatformOrganization }>(
    `/api/platform/organizations/${organizationId}/assign-sharing-group`,
    { method: "POST", body: JSON.stringify({ knowledge_sharing_group_id: knowledgeSharingGroupId }) }
  );
  return data.organization;
}

// docs/adr.md ADR-046 #1 — mirrors backend App\Support\FeatureModules; keep
// the two lists in sync by hand (small, rarely-changing set).
export const FEATURE_MODULES: { key: string; label: string }[] = [
  { key: "jw_calculators", label: "JW Agency — Calculator Suite" },
  { key: "faraid_calculator", label: "Faraid Calculator" },
  { key: "faraid_estate", label: "Faraid Calculator — Estate Workflow (1B)" },
  // docs/adr.md ADR-061 #4 — Munasakhat + Takharuj (Release 2), requires all
  // three faraid flags.
  { key: "faraid_settlement", label: "Faraid — Munasakhat & Takharuj (Release 2)" },
];

export async function assignModules(
  organizationId: number,
  enabledModules: string[]
): Promise<PlatformOrganization> {
  const data = await leaderFetch<{ organization: PlatformOrganization }>(
    `/api/platform/organizations/${organizationId}/assign-modules`,
    { method: "POST", body: JSON.stringify({ enabled_modules: enabledModules }) }
  );
  return data.organization;
}

// docs/adr.md ADR-069 #2 — cross-org date-range usage report. Deliberately
// separate from listPlatformOrganizations()'s Organization detail data —
// this is a reporting page (date-range), not org management.
export type UsageAnalyticsRow = {
  organization_id: number;
  name: string;
  code: string;
  tier: "1" | "2" | "3" | "custom";
  subscription_status: "trial" | "active" | "overdue" | "cancelled";
  created_at: string;
  chat_count: number;
  roleplay_count: number;
  // docs/adr.md ADR-069 #5/#6 — USD estimate from llm_usage_logs against
  // config/llm-rates.php, computed at report-time. Never exact — see the
  // Balance Provider page (not built yet) for actual provider balances.
  estimated_cost_usd: number;
  // prompt_tokens + completion_tokens summed across in-range llm_usage_logs
  // rows — NOT audio_seconds-based (transcription) rows, and cached_tokens
  // isn't added separately (it's a subset of prompt_tokens already).
  total_tokens: number;
};

export type UsageAnalyticsRange = { from?: string; to?: string };

export async function listUsageAnalytics(range: UsageAnalyticsRange = {}): Promise<{
  from: string;
  to: string;
  organizations: UsageAnalyticsRow[];
}> {
  const params = new URLSearchParams();
  if (range.from) params.set("from", range.from);
  if (range.to) params.set("to", range.to);
  const query = params.toString();
  return leaderFetch(`/api/platform/usage-analytics${query ? `?${query}` : ""}`);
}

export type UsageAnalyticsAgentRow = { agent_id: number; name: string; role: string; used: number };

// Purpose-level split of the same llm_usage_logs rows the org-list row's
// total_tokens/estimated_cost_usd already sum blindly across every purpose
// — powers the "Details" breakdown, a separate view from `pools` above.
export type UsageAnalyticsCostBreakdownRow = {
  purpose: "chat" | "roleplay_turn" | "coaching" | "transcription_short" | "transcription_long" | "knowledge_builder";
  count: number;
  prompt_tokens: number;
  completion_tokens: number;
  audio_seconds: number;
  estimated_cost_usd: number;
};

export type UsageAnalyticsDetail = {
  organization: { id: number; name: string; code: string; tier: "1" | "2" | "3" | "custom" };
  from: string;
  to: string;
  pools: {
    chat: { used: number; users: UsageAnalyticsAgentRow[] };
    roleplay: { used: number; users: UsageAnalyticsAgentRow[] };
  };
  cost_breakdown: UsageAnalyticsCostBreakdownRow[];
};

export async function getUsageAnalyticsDetail(
  organizationId: number,
  range: UsageAnalyticsRange = {}
): Promise<UsageAnalyticsDetail> {
  const params = new URLSearchParams();
  if (range.from) params.set("from", range.from);
  if (range.to) params.set("to", range.to);
  const query = params.toString();
  return leaderFetch(`/api/platform/usage-analytics/${organizationId}${query ? `?${query}` : ""}`);
}

// docs/adr.md ADR-069 #7, ADR-086 — "Balance Provider" page. Fixed platform-level
// accounts, not org-scoped (BYOK org keys are a separate, out-of-scope
// concern) — mirrors PlatformLlmBalanceController::PROVIDERS exactly.
export type LlmBalanceProvider = "deepseek" | "openai_embedding" | "openai_roleplay" | "deepinfra" | "elevenlabs";

export type LlmProviderBalanceEntry = {
  id: number;
  provider: LlmBalanceProvider;
  amount: string; // decimal cast, arrives as a string (same pattern as SubscriptionPayment.amount)
  note: string | null;
  recorded_by: number | null;
  recorded_by_user?: { id: number; name: string } | null;
  created_at: string;
};

export type LlmProviderBalanceSummary = {
  provider: LlmBalanceProvider;
  latest: LlmProviderBalanceEntry | null;
  history: LlmProviderBalanceEntry[];
};

export async function listLlmProviderBalances(): Promise<Record<LlmBalanceProvider, LlmProviderBalanceSummary>> {
  const data = await leaderFetch<{ balances: Record<LlmBalanceProvider, LlmProviderBalanceSummary> }>(
    "/api/platform/llm-provider-balances"
  );
  return data.balances;
}

export async function recordLlmProviderBalance(
  provider: LlmBalanceProvider,
  amount: number,
  note?: string
): Promise<LlmProviderBalanceEntry> {
  const data = await leaderFetch<{ llm_provider_balance: LlmProviderBalanceEntry }>("/api/platform/llm-provider-balances", {
    method: "POST",
    body: JSON.stringify({ provider, amount, note: note || undefined }),
  });
  return data.llm_provider_balance;
}

export async function refreshDeepseekBalance(): Promise<LlmProviderBalanceEntry> {
  const data = await leaderFetch<{ llm_provider_balance: LlmProviderBalanceEntry }>(
    "/api/platform/llm-provider-balances/refresh-deepseek",
    { method: "POST" }
  );
  return data.llm_provider_balance;
}

export async function refreshElevenlabsBalance(): Promise<LlmProviderBalanceEntry> {
  const data = await leaderFetch<{ llm_provider_balance: LlmProviderBalanceEntry }>(
    "/api/platform/llm-provider-balances/refresh-elevenlabs",
    { method: "POST" }
  );
  return data.llm_provider_balance;
}

// docs/adr.md ADR-049 — Faraid Calculator, Release 1A. Mirrors the backend
// FaraidController's hand-written JSON contract exactly (snake_case, see
// backend/app/Http/Controllers/FaraidController.php's serialize* methods) —
// keep the two in sync by hand, same as FEATURE_MODULES above.

export type FaraidDeceasedGender = "MALE" | "FEMALE";

// PRD-faraid.md §8.1-§8.3's full V1 taxonomy — kept as the complete 23-case
// union to match the backend HeirType enum exactly (case detail/result
// display need every value, even ones the input picker no longer offers).
// docs/adr.md ADR-054/ADR-055: 17 of 23 are exposed as inputs and computed
// for at least some case shapes today (SONS_SON/SONS_DAUGHTER since ADR-055
// slice 1 — isolated cases only, other combinations still UNSUPPORTED_CASE
// server-side); the 6 remote-agnate types are deliberately NOT offered as
// inputs (FARAID_HEIR_TYPES' engineSupported: false below) per PRD §8.3's
// own instruction to only expose "verified practical categories" in V1.
export type FaraidHeirType =
  | "HUSBAND" | "WIFE" | "FATHER" | "MOTHER" | "SON" | "DAUGHTER"
  | "PATERNAL_GRANDFATHER" | "PATERNAL_GRANDMOTHER" | "MATERNAL_GRANDMOTHER" | "SONS_SON" | "SONS_DAUGHTER"
  | "FULL_BROTHER" | "PATERNAL_BROTHER" | "MATERNAL_BROTHER"
  | "FULL_SISTER" | "PATERNAL_SISTER" | "MATERNAL_SISTER"
  | "FULL_BROTHERS_SON" | "PATERNAL_BROTHERS_SON"
  | "FATHERS_FULL_BROTHER" | "FATHERS_PATERNAL_BROTHER"
  | "FATHERS_FULL_BROTHERS_SON" | "FATHERS_PATERNAL_BROTHERS_SON";

export type FaraidHeirTypeMeta = {
  type: FaraidHeirType;
  label: string;
  group: "main" | "alternate" | "secondary";
  // "toggle" = single-selection 0/1 (HeirType::maxCount() === 1 on the
  // backend); "counter" = unbounded 0+.
  input: "toggle" | "counter";
  // HUSBAND/WIFE only make sense against the opposite deceased gender
  // (CalculationInput::validate() 422s the wrong one server-side too —
  // this is a UI convenience, not the only guard).
  onlyForDeceased?: FaraidDeceasedGender;
  // docs/adr.md ADR-054 #1/#2. Omitted = true. false means the backend
  // engine (FaraidEngine::SUPPORTED_TYPES) always resolves this type to
  // UNSUPPORTED_CASE today — kept in this list (so labels/case-detail
  // display stay complete for any pre-existing data) but filtered out of
  // every heir-picking UI (grid + impediment declarations) so a user can't
  // pick something the server can't compute. SONS_SON/SONS_DAUGHTER is a
  // temporary flip pending ADR-054 #1's build (PRD §12.7 mandates V1
  // support); the 6 remote-agnate types are a permanent UI cut per PRD
  // §8.3's own instruction ("UI should only expose verified practical
  // categories for V1"), not a temporary gap.
  engineSupported?: boolean;
};

export const FARAID_HEIR_TYPES: FaraidHeirTypeMeta[] = [
  { type: "HUSBAND", label: "Suami", group: "main", input: "toggle", onlyForDeceased: "FEMALE" },
  { type: "WIFE", label: "Isteri", group: "main", input: "counter", onlyForDeceased: "MALE" },
  { type: "FATHER", label: "Bapa", group: "main", input: "toggle" },
  { type: "MOTHER", label: "Ibu", group: "main", input: "toggle" },
  { type: "SON", label: "Anak Lelaki", group: "main", input: "counter" },
  { type: "DAUGHTER", label: "Anak Perempuan", group: "main", input: "counter" },
  { type: "PATERNAL_GRANDFATHER", label: "Datuk (Bapa kepada Bapa)", group: "alternate", input: "toggle" },
  { type: "PATERNAL_GRANDMOTHER", label: "Nenek (Ibu kepada Bapa)", group: "alternate", input: "toggle" },
  { type: "MATERNAL_GRANDMOTHER", label: "Nenek (Ibu kepada Ibu)", group: "alternate", input: "toggle" },
  // docs/adr.md ADR-055 slice 1 — engine now computes the isolated (no
  // daughter/father/paternal-grandfather/sibling) cases for real; other
  // combinations still fail safe to UNSUPPORTED_CASE server-side rather
  // than being hidden client-side (same bar as e.g. grandfather+sibling
  // combinations, which were never UI-gated either).
  { type: "SONS_SON", label: "Cucu Lelaki (Anak Lelaki kepada Anak Lelaki)", group: "alternate", input: "counter" },
  { type: "SONS_DAUGHTER", label: "Cucu Perempuan (Anak Perempuan kepada Anak Lelaki)", group: "alternate", input: "counter" },
  { type: "FULL_BROTHER", label: "Saudara Lelaki Seibu Sebapa", group: "secondary", input: "counter" },
  { type: "PATERNAL_BROTHER", label: "Saudara Lelaki Sebapa", group: "secondary", input: "counter" },
  { type: "MATERNAL_BROTHER", label: "Saudara Lelaki Seibu", group: "secondary", input: "counter" },
  { type: "FULL_SISTER", label: "Saudara Perempuan Seibu Sebapa", group: "secondary", input: "counter" },
  { type: "PATERNAL_SISTER", label: "Saudara Perempuan Sebapa", group: "secondary", input: "counter" },
  { type: "MATERNAL_SISTER", label: "Saudara Perempuan Seibu", group: "secondary", input: "counter" },
  { type: "FULL_BROTHERS_SON", label: "Anak Saudara Lelaki (anak kepada Saudara Lelaki Seibu Sebapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "PATERNAL_BROTHERS_SON", label: "Anak Saudara Lelaki (anak kepada Saudara Lelaki Sebapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "FATHERS_FULL_BROTHER", label: "Bapa Saudara (Saudara Lelaki Seibu Sebapa kepada Bapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "FATHERS_PATERNAL_BROTHER", label: "Bapa Saudara (Saudara Lelaki Sebapa kepada Bapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "FATHERS_FULL_BROTHERS_SON", label: "Sepupu (anak kepada Bapa Saudara Seibu Sebapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "FATHERS_PATERNAL_BROTHERS_SON", label: "Sepupu (anak kepada Bapa Saudara Sebapa)", group: "secondary", input: "counter", engineSupported: false },
];

export const FARAID_HEIR_TYPE_LABELS: Record<FaraidHeirType, string> = Object.fromEntries(
  FARAID_HEIR_TYPES.map((h) => [h.type, h.label])
) as Record<FaraidHeirType, string>;

export type FaraidRational = {
  numerator: number;
  denominator: number;
  display: string;
  percentage: number;
};

// docs/adr.md ADR-051, PRD-faraid.md §13.1/§9. SLAVERY_LEGACY exists on the
// backend enum but is deliberately not offered as a UI option (PRD §3.1/
// §8.4 — "not a practical modern consumer input").
export type FaraidImpedimentType = "MURDER" | "DIFFERENT_RELIGION" | "APOSTASY" | "SLAVERY_LEGACY";
export type FaraidImpedimentDetermination = "CONFIRMED_BY_AUTHORITY" | "DISPUTED" | "UNKNOWN";

// Covers all 4 backend values for display purposes — the input UI
// (FaraidImpedimentDeclarations) only offers the first 3 (PRD §3.1/§8.4).
export const FARAID_IMPEDIMENT_TYPE_LABELS: Record<FaraidImpedimentType, string> = {
  MURDER: "Pembunuhan",
  DIFFERENT_RELIGION: "Beza Agama",
  APOSTASY: "Murtad",
  SLAVERY_LEGACY: "Perhambaan (Sejarah)",
};

export const FARAID_IMPEDIMENT_DETERMINATION_LABELS: Record<FaraidImpedimentDetermination, string> = {
  CONFIRMED_BY_AUTHORITY: "Disahkan oleh Pihak Berkuasa",
  DISPUTED: "Dipertikaikan",
  UNKNOWN: "Tidak Diketahui",
};

export type FaraidHeirImpedimentInput = {
  type: FaraidHeirType;
  count: number;
  impediment_type: FaraidImpedimentType;
  impediment_determination: FaraidImpedimentDetermination;
};

// docs/adr.md ADR-060, PRD-faraid.md §9 — one named heir, mirroring the
// backend NamedHeirInput exactly.
export type FaraidAliveAtDeathStatus = "YES" | "NO" | "UNKNOWN";
export type FaraidReligionStatus = "MUSLIM" | "NON_MUSLIM" | "DISPUTED" | "UNKNOWN";
export type FaraidLineageStatus = "CONFIRMED" | "DISPUTED" | "UNKNOWN";

export type FaraidNamedHeirInput = {
  type: FaraidHeirType;
  name?: string | null;
  alive_at_death_status: FaraidAliveAtDeathStatus;
  religion_status: FaraidReligionStatus;
  lineage_status: FaraidLineageStatus;
  impediment_type?: FaraidImpedimentType | null;
  impediment_determination?: FaraidImpedimentDetermination | null;
};

export const FARAID_ALIVE_AT_DEATH_LABELS: Record<FaraidAliveAtDeathStatus, string> = {
  YES: "Hidup",
  NO: "Meninggal sebelum si mati",
  UNKNOWN: "Tidak Diketahui",
};

export const FARAID_RELIGION_LABELS: Record<FaraidReligionStatus, string> = {
  MUSLIM: "Muslim",
  NON_MUSLIM: "Bukan Islam",
  DISPUTED: "Dipertikaikan",
  UNKNOWN: "Tidak Diketahui",
};

export const FARAID_LINEAGE_LABELS: Record<FaraidLineageStatus, string> = {
  CONFIRMED: "Disahkan",
  DISPUTED: "Dipertikaikan",
  UNKNOWN: "Tidak Diketahui",
};

export type FaraidHeirResult = {
  heir_type: FaraidHeirType;
  // docs/adr.md ADR-060 #11 — per-individual results carry the person's
  // name; null in quick mode (grouped by type).
  name: string | null;
  status: "ELIGIBLE" | "BLOCKED" | "DISQUALIFIED" | "REVIEW_REQUIRED";
  method: string | null;
  original_share: FaraidRational | null;
  final_share: FaraidRational | null;
  blocked_by: FaraidHeirType | null;
  rule_ids: string[];
  explanation_keys: string[];
  amount_sen: number | null;
};

export type FaraidCalculationResult = {
  status: "INPUT_ERROR" | "CALCULATED" | "REVIEW_REQUIRED" | "UNSUPPORTED_CASE";
  profile: string;
  profile_version: string;
  heirs: FaraidHeirResult[];
  blocked_heirs: FaraidHeirResult[];
  case_flags: string[];
  assumptions: string[];
  warnings: string[];
  residue_recipient: string | null;
  residue_share: FaraidRational | null;
  residue_amount_sen: number | null;
  net_estate_sen: number | null;
  trace: Array<{
    sequence: number;
    stage: string;
    message_key: string;
    rule_id: string | null;
    data: Record<string, unknown>;
    source_ids: string[];
  }>;
  source_ids: string[];
};

export type FaraidCaseHeirRow = {
  id: number;
  heir_type: FaraidHeirType;
  count: number;
  impediment_type: FaraidImpedimentType | null;
  impediment_determination: FaraidImpedimentDetermination | null;
  // docs/adr.md ADR-060 #6 — null for quick-mode aggregate rows; set for
  // named-mode person rows.
  person_name: string | null;
  alive_at_death_status: FaraidAliveAtDeathStatus | null;
  religion_status: FaraidReligionStatus | null;
  lineage_status: FaraidLineageStatus | null;
};

// docs/adr.md ADR-050 #1/#2 — Release 1B estate workflow types. Mirrors
// FaraidController's validation/serialization exactly.
export type FaraidAssetType = "CASH" | "BANK" | "PROPERTY" | "VEHICLE" | "INVESTMENT" | "KWSP" | "TAKAFUL" | "OTHER";
export type FaraidAssetStatus = "INCLUDED" | "EXCLUDED" | "PENDING_REVIEW";
export type FaraidObligationType = "FUNERAL" | "BANK" | "PERSONAL" | "ZAKAT" | "NAZAR" | "OTHER";
export type FaraidObligationStatus = "CONFIRMED" | "DISPUTED" | "PENDING";
export type FaraidWasiatValidationStatus = "NONE" | "VALIDATED" | "PENDING" | "DISPUTED";
export type FaraidYesNoUnknown = "YES" | "NO" | "UNKNOWN";
export type FaraidConsentStatus = "YES" | "NO" | "NOT_APPLICABLE" | "UNKNOWN";
export type FaraidHartaSepencarianStatus = "NONE" | "PENDING" | "CONFIRMED" | "REJECTED";

export type FaraidAsset = {
  id?: number;
  type: FaraidAssetType;
  description: string;
  estimated_value_sen: number;
  estate_status: FaraidAssetStatus;
  ownership_numerator?: number | null;
  ownership_denominator?: number | null;
  source_reference?: string | null;
};

export type FaraidObligation = {
  id?: number;
  type: FaraidObligationType;
  amount_sen: number;
  status: FaraidObligationStatus;
  reference?: string | null;
};

export type FaraidCase = {
  id: number;
  organization_id: number;
  owner_id: number;
  case_number: string;
  // docs/adr.md ADR-058 — verified_internal = a leader attested the case.
  status: "draft" | "calculated" | "review_required" | "verified_internal";
  // docs/adr.md ADR-060 #5 — per-case input mode (quick | named).
  mode: "quick" | "named";
  deceased_gender: FaraidDeceasedGender;
  rule_profile_key: string;
  net_estate_sen: number | null;
  net_estate_status: "unresolved" | "final";
  wasiat_amount_sen: number | null;
  wasiat_validation_status: FaraidWasiatValidationStatus;
  wasiat_beneficiary_is_heir: FaraidYesNoUnknown;
  wasiat_heirs_consented: FaraidConsentStatus;
  harta_sepencarian_claim_status: FaraidHartaSepencarianStatus;
  harta_sepencarian_confirmed_amount_sen: number | null;
  harta_sepencarian_reference: string | null;
  // docs/adr.md ADR-058 — VERIFIED_INTERNAL review stamp.
  reviewed_by: number | null;
  reviewed_by_name: string | null;
  reviewed_at: string | null;
  review_note: string | null;
  // docs/adr.md ADR-061 #3 — Munasakhat chain links (null for root cases).
  parent_case_id: number | null;
  origin_entitlement_id: number | null;
  origin_snapshot_id: number | null;
  death_sequence: number;
  // docs/adr.md ADR-061 #3/#10 — the chain, loaded in both directions on
  // show() so any node can render A → B → C.
  parent_case?: Pick<FaraidCase, "id" | "case_number" | "status" | "mode" | "deceased_gender" | "death_sequence" | "created_at"> | null;
  child_cases?: Array<Pick<FaraidCase, "id" | "case_number" | "status" | "mode" | "deceased_gender" | "death_sequence" | "origin_entitlement_id" | "origin_snapshot_id" | "created_at">>;
  owner?: { id: number; name: string };
  created_at: string;
  updated_at: string;
  heirs?: FaraidCaseHeirRow[];
  assets?: FaraidAsset[];
  obligations?: FaraidObligation[];
  settlements?: Array<{
    id: number;
    case_id: number;
    snapshot_id: number;
    settlement_number: string;
    type: string;
    status: FaraidSettlementStatus;
    created_at: string;
    updated_at: string;
  }>;
  snapshots?: Array<{
    id: number;
    engine_version: string;
    rule_profile_version: string;
    result_json: FaraidCalculationResult;
    created_at: string;
  }>;
};

export type FaraidCalculateInput = {
  deceased_gender: FaraidDeceasedGender;
  // docs/adr.md ADR-060 — exactly one of the two heir shapes (backend
  // validates `prohibits`): aggregate counts (quick) OR named persons.
  heirs?: Array<{ type: FaraidHeirType; count: number } | FaraidHeirImpedimentInput>;
  named_heirs?: FaraidNamedHeirInput[];
  net_estate_sen?: number | null;
};

export async function calculateFaraidCase(
  input: FaraidCalculateInput
): Promise<{ case: FaraidCase; result: FaraidCalculationResult }> {
  return leaderFetch("/api/faraid/calculate", { method: "POST", body: JSON.stringify(input) });
}

// PRD §31.2 — live preview while the stepper is filled in, never persisted.
export async function validateFaraidCalculation(input: FaraidCalculateInput): Promise<FaraidCalculationResult> {
  const data = await leaderFetch<{ result: FaraidCalculationResult }>("/api/faraid/validate", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.result;
}

export async function listFaraidCases(): Promise<Paginated<FaraidCase>> {
  const data = await leaderFetch<{ faraid_cases: Paginated<FaraidCase> }>("/api/faraid/cases");
  return data.faraid_cases;
}

// docs/adr.md ADR-058 — leader-only review surface: org-wide cases eligible
// for verification (calculated/review_required + locked), review_required
// first. Mirrors FaraidController::reviewQueue().
export async function listFaraidReviewQueue(): Promise<Paginated<FaraidCase>> {
  const data = await leaderFetch<{ faraid_cases: Paginated<FaraidCase> }>("/api/faraid/review-queue");
  return data.faraid_cases;
}

// docs/adr.md ADR-058 — VERIFIED_INTERNAL transition (leader-only, org-scoped).
export async function verifyFaraidCase(id: number, reviewNote?: string | null): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>(`/api/faraid/cases/${id}/verify`, {
    method: "POST",
    body: JSON.stringify({ review_note: reviewNote ?? null }),
  });
  return data.faraid_case;
}

export async function getFaraidCase(id: number): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>(`/api/faraid/cases/${id}`);
  return data.faraid_case;
}

// docs/adr.md ADR-054 #4/#5, PRD-faraid.md §31.3/§7. Mirrors
// FaraidController::serializeProfile()/showProfile() exactly.
export type FaraidRuleProfileSummary = {
  key: string;
  version: string;
  akdariyyah_enabled: boolean;
  engine_version: string;
};

export type FaraidRuleSourceRow = {
  id: number;
  title: string;
  authority: string;
  domain: string;
  jurisdiction: string;
  source_tier: string;
  reviewed_at: string | null;
  notes: string | null;
};

export type FaraidRuleProfileDetail = FaraidRuleProfileSummary & {
  sources: FaraidRuleSourceRow[];
};

export async function listFaraidProfiles(): Promise<FaraidRuleProfileSummary[]> {
  const data = await leaderFetch<{ profiles: FaraidRuleProfileSummary[] }>("/api/faraid/profiles");
  return data.profiles;
}

export async function getFaraidProfile(key: string): Promise<FaraidRuleProfileDetail> {
  const data = await leaderFetch<{ profile: FaraidRuleProfileDetail }>(`/api/faraid/profiles/${key}`);
  return data.profile;
}

// docs/adr.md ADR-057 #3 — rule explanation register ("Mengapa bahagian
// ini?"). Platform-level static content, fetched once per client session and
// looked up by rule_id in the result view. Mirrors FaraidController::rules().
export type FaraidRuleExplanation = {
  rule_id: string;
  name: string;
  explanation: string;
  source_ids: string[];
};

let ruleExplanationsCache: FaraidRuleExplanation[] | null = null;

// ADR-057 #3 — module-level cache: the register is static (~10-20KB) and
// identical for every org, so fetch it once per client session and reuse.
// Deliberately NOT gated by the faraid module (an org without the module
// still sees rules in old results/snapshots).
export async function getFaraidRuleExplanations(): Promise<FaraidRuleExplanation[]> {
  if (ruleExplanationsCache !== null) {
    return ruleExplanationsCache;
  }
  const data = await leaderFetch<{ rules: FaraidRuleExplanation[] }>("/api/faraid/rules");
  ruleExplanationsCache = data.rules;
  return ruleExplanationsCache;
}

export async function deleteFaraidCase(id: number): Promise<void> {
  await leaderFetch(`/api/faraid/cases/${id}`, { method: "DELETE" });
}

// docs/adr.md ADR-050 — Release 1B, draft-then-lock lifecycle.

export async function createFaraidDraftCase(
  deceasedGender: FaraidDeceasedGender,
  mode?: "quick" | "named"
): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>("/api/faraid/cases", {
    method: "POST",
    body: JSON.stringify({ deceased_gender: deceasedGender, mode }),
  });
  return data.faraid_case;
}

export type FaraidDraftUpdateInput = {
  deceased_gender: FaraidDeceasedGender;
  // docs/adr.md ADR-060 — the draft's mode (set at store) decides which
  // shape update() accepts: heirs for quick, named_heirs for named.
  heirs?: Array<{ type: FaraidHeirType; count: number } | FaraidHeirImpedimentInput>;
  named_heirs?: FaraidNamedHeirInput[];
  assets?: FaraidAsset[];
  obligations?: FaraidObligation[];
  wasiat_amount_sen?: number | null;
  wasiat_validation_status?: FaraidWasiatValidationStatus;
  wasiat_beneficiary_is_heir?: FaraidYesNoUnknown;
  wasiat_heirs_consented?: FaraidConsentStatus;
  harta_sepencarian_claim_status?: FaraidHartaSepencarianStatus;
  harta_sepencarian_confirmed_amount_sen?: number | null;
  harta_sepencarian_reference?: string | null;
};

// Replace-style — the whole editable draft state is submitted each call
// (FaraidController::update()'s own contract, ADR-050 #5). Before the
// case's first lock, everything is freely editable; after, the backend
// 422s if deceased_gender/heirs differ from what's already stored.
export async function updateFaraidDraftCase(id: number, input: FaraidDraftUpdateInput): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>(`/api/faraid/cases/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.faraid_case;
}

// "Kira & Kunci" — runs the engine + net-estate calculation + (once fully
// resolved) exact-conservation money allocation, and persists a new
// immutable snapshot. Safe to call again later on the same case once
// unresolved financial facts get resolved (re-lock, ADR-050 #7).
export async function lockFaraidCase(id: number): Promise<{ faraid_case: FaraidCase; result: FaraidCalculationResult }> {
  return leaderFetch(`/api/faraid/cases/${id}/lock`, { method: "POST" });
}

// ---------------------------------------------------------------------------
// docs/adr.md ADR-061 — Release 2 (Munasakhat + Takharuj).
// ---------------------------------------------------------------------------

export type FaraidSettlementMethod =
  | "EQUAL_SPLIT"
  | "PER_FARAID_RATIO"
  | "PER_CONTRIBUTION"
  | "DESIGNATED_RECIPIENT"
  | "PROPORTIONAL_RENORMALIZE";

export type FaraidCompensationSource = "EXTERNAL" | "ESTATE";

export type FaraidSettlementStatus = "DRAFT" | "CONSENT_PENDING" | "AGREED" | "CANCELLED";

export type FaraidSettlementResult = {
  net_estate_sen: number;
  total_compensation_sen: number;
  is_conserved: boolean;
  invariant_message: string;
  original_amount_sen: Record<string, number>;
  adjustment_sen: Record<string, number>;
  final_amount_sen: Record<string, number>;
  final_share: Record<string, string>;
};

export type FaraidSettlement = {
  id: number;
  case_id: number;
  snapshot_id: number;
  settlement_number: string;
  type: "TAKHARUJ";
  status: FaraidSettlementStatus;
  method: {
    value: FaraidSettlementMethod;
    label: string;
    explanation: string;
    source_ids: string[];
  };
  compensation_source: {
    value: FaraidCompensationSource;
    label: string;
    explanation: string;
    source_ids: string[];
  };
  participants: Array<{ name: string; heir_type: FaraidHeirType; role: string }>;
  withdrawals: Record<string, string>;
  compensation: Record<string, number>;
  contributions?: Record<string, number> | null;
  designated_fractions?: Record<string, string> | null;
  consent_records: Array<{
    name: string;
    role: string;
    consented: boolean;
    note: string | null;
    consented_at: string | null;
  }>;
  result: FaraidSettlementResult;
  created_by: number;
  created_at: string;
  updated_at: string;
};

export type FaraidSettlementInput = {
  method: FaraidSettlementMethod;
  compensation_source: FaraidCompensationSource;
  withdrawals: Record<string, string>;
  compensation?: Record<string, number>;
  contributions?: Record<string, number>;
  designated_fractions?: Record<string, string>;
};

export type FaraidConsentRecordInput = {
  name: string;
  role: string;
  consented: boolean;
  note?: string | null;
};

// docs/adr.md ADR-061 #9 — auto-creates a child draft for named heir X of a
// locked, final parent case.
export async function createMunasakhatCase(parentId: number, originEntitlementId: number): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>(`/api/faraid/cases/${parentId}/munasakhat`, {
    method: "POST",
    body: JSON.stringify({ origin_entitlement_id: originEntitlementId }),
  });
  return data.faraid_case;
}

// docs/adr.md ADR-061 #14/#15 — create a settlement (DRAFT) on a locked, final case.
export async function createFaraidSettlement(caseId: number, input: FaraidSettlementInput): Promise<FaraidSettlement> {
  const data = await leaderFetch<{ settlement: FaraidSettlement }>(`/api/faraid/cases/${caseId}/settlements`, {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.settlement;
}

export async function listFaraidSettlements(caseId: number): Promise<FaraidSettlement[]> {
  const data = await leaderFetch<{ settlements: FaraidSettlement[] }>(`/api/faraid/cases/${caseId}/settlements`);
  return data.settlements;
}

export async function getFaraidSettlement(id: number): Promise<FaraidSettlement> {
  const data = await leaderFetch<{ settlement: FaraidSettlement }>(`/api/faraid/settlements/${id}`);
  return data.settlement;
}

export async function updateFaraidSettlement(id: number, input: FaraidSettlementInput): Promise<FaraidSettlement> {
  const data = await leaderFetch<{ settlement: FaraidSettlement }>(`/api/faraid/settlements/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.settlement;
}

export async function transitionFaraidSettlement(
  id: number,
  status: Exclude<FaraidSettlementStatus, "DRAFT">,
  consentRecords?: FaraidConsentRecordInput[]
): Promise<FaraidSettlement> {
  const data = await leaderFetch<{ settlement: FaraidSettlement }>(`/api/faraid/settlements/${id}/status`, {
    method: "PATCH",
    body: JSON.stringify({ status, consent_records: consentRecords }),
  });
  return data.settlement;
}

export async function deleteFaraidSettlement(id: number): Promise<void> {
  await leaderFetch(`/api/faraid/settlements/${id}`, { method: "DELETE" });
}

// docs/adr.md ADR-070 — Support Ticket. Agent+leader accessible (bare
// /api/support-tickets/*, ADR-070 #1's visibility split is enforced
// server-side, not by which routes exist) and founder-side (/api/platform/
// support-tickets/*, EnsurePlatformAdmin). One shared type set — the
// platform-side `creator.organization` field is simply absent on the
// org-side response rather than needing a parallel type.
export type SupportTicketCategory = "bug" | "feature_request" | "other";
export type SupportTicketPriority = "low" | "medium" | "high";
export type SupportTicketStatus = "open" | "in_progress" | "on_hold" | "solved";

export type SupportTicketAttachment = {
  id: number;
  object_key: string;
  filename: string;
  mime_type: string;
  size: number;
};

export type SupportTicketMessage = {
  id: number;
  body: string;
  author: { id: number; name: string; role: "leader" | "agent" | "platform_admin" } | null;
  attachments: SupportTicketAttachment[];
  created_at: string;
};

export type SupportTicketSummary = {
  id: number;
  organization_id: number;
  subject: string;
  category: SupportTicketCategory;
  // ADR-070 #7 (corrected) — founder-only triage/filter tool, never
  // submitter-set. Starts null; the org-side UI never shows or edits this.
  priority: SupportTicketPriority | null;
  status: SupportTicketStatus;
  created_at: string;
  creator: { id: number; name: string; email?: string; organization?: { id: number; name: string } } | null;
};

export type SupportTicketDetail = SupportTicketSummary & {
  messages: SupportTicketMessage[];
};

export type SupportTicketCounts = { total: number; open: number; solved: number };

export type SupportTicketFilters = { group?: "open" | "solved" };

export type NewSupportTicketAttachment = { object_key: string; filename: string; mime_type: string; size: number };

// ADR-070 #8 — extension allowlist mirrors SupportTicketController::ALLOWED_ATTACHMENT_EXTENSIONS.
export const SUPPORT_TICKET_ALLOWED_EXTENSIONS = ["png", "jpg", "jpeg", "webp", "mp4", "pdf"];
export const SUPPORT_TICKET_MAX_ATTACHMENT_SIZE = 20 * 1024 * 1024;

export async function listSupportTickets(
  filters: SupportTicketFilters = {}
): Promise<{ tickets: Paginated<SupportTicketSummary>; counts: SupportTicketCounts }> {
  const query = new URLSearchParams();
  if (filters.group) query.set("group", filters.group);
  const qs = query.toString();
  const data = await leaderFetch<{ support_tickets: Paginated<SupportTicketSummary>; counts: SupportTicketCounts }>(
    `/api/support-tickets${qs ? `?${qs}` : ""}`
  );
  return { tickets: data.support_tickets, counts: data.counts };
}

export async function getSupportTicket(id: number): Promise<SupportTicketDetail> {
  const data = await leaderFetch<{ support_ticket: SupportTicketDetail }>(`/api/support-tickets/${id}`);
  return data.support_ticket;
}

export async function createSupportTicket(input: {
  subject: string;
  category?: SupportTicketCategory;
  body: string;
  attachments?: NewSupportTicketAttachment[];
}): Promise<SupportTicketDetail> {
  const data = await leaderFetch<{ support_ticket: SupportTicketDetail }>("/api/support-tickets", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.support_ticket;
}

// ADR-070 #5 — metadata only (subject/category), creator-only, any status.
// Status (founder-only, #2) and priority (founder-only, #7) are never
// params here.
export async function updateSupportTicket(
  id: number,
  input: { subject?: string; category?: SupportTicketCategory }
): Promise<SupportTicketSummary> {
  const data = await leaderFetch<{ support_ticket: SupportTicketSummary }>(`/api/support-tickets/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.support_ticket;
}

// ADR-070 #6 — creator-only, backend 422s unless status=open.
export async function deleteSupportTicket(id: number): Promise<void> {
  await leaderFetch(`/api/support-tickets/${id}`, { method: "DELETE" });
}

export async function replySupportTicket(
  id: number,
  body: string,
  attachments?: NewSupportTicketAttachment[]
): Promise<SupportTicketMessage> {
  const data = await leaderFetch<{ support_ticket_message: SupportTicketMessage }>(`/api/support-tickets/${id}/messages`, {
    method: "POST",
    body: JSON.stringify({ body, attachments }),
  });
  return data.support_ticket_message;
}

// Same signed-GET-URL pattern as subscription-payment receipts — the
// object_key is never exposed as a public URL, this resolves a short-lived
// one on demand (10 minutes, matches downloadReceipt's own window).
export async function getSupportTicketAttachmentUrl(ticketId: number, attachmentId: number): Promise<string> {
  const data = await leaderFetch<{ url: string }>(`/api/support-tickets/${ticketId}/attachments/${attachmentId}/download`);
  return data.url;
}

export async function getPlatformSupportTicketAttachmentUrl(ticketId: number, attachmentId: number): Promise<string> {
  const data = await leaderFetch<{ url: string }>(
    `/api/platform/support-tickets/${ticketId}/attachments/${attachmentId}/download`
  );
  return data.url;
}

export async function presignSupportTicketAttachment(
  extension: string
): Promise<{ upload_url: string; headers: Record<string, string>; object_key: string }> {
  return leaderFetch("/api/support-tickets/attachments/presign", {
    method: "POST",
    body: JSON.stringify({ extension }),
  });
}

// Browser PUTs straight to R2 (same reasoning as uploadRecordingToR2) — not
// wrapped in apiFetch/leaderFetch, no Sanctum session on a signed URL.
export async function uploadSupportTicketAttachmentToR2(
  uploadUrl: string,
  headers: Record<string, string>,
  file: Blob
): Promise<void> {
  const res = await fetch(uploadUrl, { method: "PUT", headers, body: file });
  if (!res.ok) throw new ApiError("The upload failed. Please try again.", res.status);
}

// Founder-side (/api/platform/support-tickets/*).
export async function listPlatformSupportTickets(
  filters: SupportTicketFilters & {
    category?: SupportTicketCategory;
    organization_id?: number;
    priority?: SupportTicketPriority;
  } = {}
): Promise<{ tickets: Paginated<SupportTicketSummary>; counts: SupportTicketCounts }> {
  const query = new URLSearchParams();
  if (filters.group) query.set("group", filters.group);
  if (filters.category) query.set("category", filters.category);
  if (filters.organization_id) query.set("organization_id", String(filters.organization_id));
  if (filters.priority) query.set("priority", filters.priority);
  const qs = query.toString();
  const data = await leaderFetch<{ support_tickets: Paginated<SupportTicketSummary>; counts: SupportTicketCounts }>(
    `/api/platform/support-tickets${qs ? `?${qs}` : ""}`
  );
  return { tickets: data.support_tickets, counts: data.counts };
}

export async function getPlatformSupportTicket(id: number): Promise<SupportTicketDetail> {
  const data = await leaderFetch<{ support_ticket: SupportTicketDetail }>(`/api/platform/support-tickets/${id}`);
  return data.support_ticket;
}

// ADR-070 #3 — a founder reply never auto-changes status; updateSupportTicketStatus is separate and explicit.
export async function replyPlatformSupportTicket(id: number, body: string): Promise<SupportTicketMessage> {
  const data = await leaderFetch<{ support_ticket_message: SupportTicketMessage }>(
    `/api/platform/support-tickets/${id}/messages`,
    { method: "POST", body: JSON.stringify({ body }) }
  );
  return data.support_ticket_message;
}

export async function updateSupportTicketStatus(id: number, status: SupportTicketStatus): Promise<SupportTicketSummary> {
  const data = await leaderFetch<{ support_ticket: SupportTicketSummary }>(`/api/platform/support-tickets/${id}/status`, {
    method: "PUT",
    body: JSON.stringify({ status }),
  });
  return data.support_ticket;
}

// ADR-070 #7 (corrected) — founder-only triage/filter tool.
export async function updateSupportTicketPriority(
  id: number,
  priority: SupportTicketPriority | null
): Promise<SupportTicketSummary> {
  const data = await leaderFetch<{ support_ticket: SupportTicketSummary }>(`/api/platform/support-tickets/${id}/priority`, {
    method: "PUT",
    body: JSON.stringify({ priority }),
  });
  return data.support_ticket;
}

// docs/adr.md ADR-077 — Client Tracker, generic feature for every org (not
// module-gated, unlike Calculators). Agent sees own records only; leader
// sees the whole org but agent-owned rows are view-only — the ownership
// split is enforced server-side (403), the manager just hides edit/delete.
export type ClientRecordPolicyStatus = "inforce" | "lapsed" | "pending";
export type ClientRecordPaymentStatus = "done" | "pending";
export type ClientRecordPaymentMethod = "biro_angkasa" | "card" | "bank";

export type ClientRecord = {
  id: number;
  organization_id: number;
  created_by: number;
  client_name: string;
  date: string;
  ic_number: string | null;
  certificate_number: string | null;
  phone_number: string | null;
  payment_status: ClientRecordPaymentStatus | null;
  monthly_sen: number | null;
  payment_collected: 1 | 2 | 3 | null;
  payment_method: ClientRecordPaymentMethod | null;
  due_date: string | null;
  issue_date: string | null;
  policy_status: ClientRecordPolicyStatus | null;
  wasiat: boolean | null;
  birthday: string | null;
  area: string | null;
  school_name: string | null;
  retired: boolean | null;
  creator: { id: number; name: string } | null;
};

export type ClientRecordInput = {
  client_name: string;
  date: string;
  ic_number?: string | null;
  certificate_number?: string | null;
  phone_number?: string | null;
  payment_status?: ClientRecordPaymentStatus | null;
  monthly_sen?: number | null;
  payment_collected?: 1 | 2 | 3 | null;
  payment_method?: ClientRecordPaymentMethod | null;
  due_date?: string | null;
  issue_date?: string | null;
  policy_status?: ClientRecordPolicyStatus | null;
  wasiat?: boolean | null;
  birthday?: string | null;
  area?: string | null;
  school_name?: string | null;
  retired?: boolean | null;
};

export type ClientRecordFilters = {
  search?: string;
  policy_status?: ClientRecordPolicyStatus;
  payment_status?: ClientRecordPaymentStatus;
};

export async function listClientRecords(filters: ClientRecordFilters = {}): Promise<ClientRecord[]> {
  const params = new URLSearchParams();
  if (filters.search) params.set("search", filters.search);
  if (filters.policy_status) params.set("policy_status", filters.policy_status);
  if (filters.payment_status) params.set("payment_status", filters.payment_status);
  const qs = params.toString();
  const data = await leaderFetch<{ client_records: ClientRecord[] }>(`/api/client-records${qs ? `?${qs}` : ""}`);
  return data.client_records;
}

export async function createClientRecord(input: ClientRecordInput): Promise<ClientRecord> {
  const data = await leaderFetch<{ client_record: ClientRecord }>("/api/client-records", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.client_record;
}

export async function updateClientRecord(id: number, input: ClientRecordInput): Promise<ClientRecord> {
  const data = await leaderFetch<{ client_record: ClientRecord }>(`/api/client-records/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.client_record;
}

export async function deleteClientRecord(id: number): Promise<void> {
  await leaderFetch<void>(`/api/client-records/${id}`, { method: "DELETE" });
}

// docs/adr.md ADR-083 — bulk CSV import. The frontend normalizes + previews
// rows locally (src/lib/clientImport/), then submits the final payload with a
// duplicate-handling mode; the server re-validates every row and re-derives
// duplicates against records the caller owns.
export type ClientRecordImportMode = "create_all" | "skip_duplicates" | "overwrite";

export type ClientRecordImportResult = {
  created: number;
  updated: number;
  duplicates_skipped: number;
  skipped: { row: number; reason: string }[];
};

export async function importClientRecords(
  records: ClientRecordInput[],
  mode: ClientRecordImportMode
): Promise<ClientRecordImportResult> {
  const data = await leaderFetch<ClientRecordImportResult>("/api/client-records/import", {
    method: "POST",
    body: JSON.stringify({ mode, records }),
  });
  return data;
}

// docs/adr.md ADR-088 — Zero-PII AI normalizer for Client Tracker CSV imports.
export type ClientImportAiSuggestion = {
  header_mappings: Array<{ colIndex: number; field: string }>;
  value_mappings: Record<string, Record<string, string | number | boolean | null>>;
};

export async function getClientImportAiSuggestions(payload: {
  unmappedHeaders: Array<{ colIndex: number; header: string; samples: string[] }>;
  unmappedEnumValues: Array<{ field: string; rawValues: string[] }>;
}): Promise<ClientImportAiSuggestion> {
  return leaderFetch<ClientImportAiSuggestion>("/llm/client-import-suggest", {
    method: "POST",
    body: JSON.stringify(payload),
  });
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


