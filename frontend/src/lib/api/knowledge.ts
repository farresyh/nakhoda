import { leaderFetch, type Paginated, type SharingGroupOrigin, type TeamLeader } from "./helpers";
import type { ConversationMessage } from "./chat";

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

// KNOW-1, KNOW-2, KNOW-7. Lifecycle transitions (publish/unpublish/archive/restore) are Task #4.
export type KnowledgeItemStatus = "draft" | "published" | "archived";

export type KnowledgeVersion = {
  id: number;
  knowledge_item_id: number;
  version_number: number;
  approved_content: string;
  renewal_receipt_days?: number | null;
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
  language?: string;
  tags?: string[];
  question_variations?: string | null;
  customer_response_example?: string | null;
  is_official_fact?: boolean;
  effective_date?: string | null;
} & (
  | { approved_content: string; renewal_receipt_days?: never }
  | { renewal_receipt_days: number; approved_content?: never }
);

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
  preview_revision?: string | null;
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

// BUILD-6 — regenerate one field on the existing Knowledge Library edit
// page. `currentDraft` is whatever partial context is useful for staying
// consistent (title/approved_content/etc, leader's own current edits).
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
