/**
 * Sanctum SPA client (docs/adr.md ADR-003). Every call goes through this
 * app's own relative paths (/api, /sanctum) — never the backend URL directly
 * — so next.config.ts's rewrite proxy applies and the browser treats the
 * session cookie as same-origin.
 */

function getCookie(name: string): string | undefined {
  return document.cookie
    .split("; ")
    .find((row) => row.startsWith(`${name}=`))
    ?.split("=")[1];
}

async function ensureCsrfCookie(): Promise<void> {
  await fetch("/sanctum/csrf-cookie", { credentials: "include" });
}

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public errors?: Record<string, string[]>
  ) {
    super(message);
  }
}

async function apiFetch(path: string, options: RequestInit = {}): Promise<Response> {
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");
  // FormData (file uploads) must NOT get an explicit Content-Type — the
  // browser sets its own multipart boundary. Only JSON string bodies do.
  if (options.body && typeof options.body === "string") headers.set("Content-Type", "application/json");

  const xsrfToken = getCookie("XSRF-TOKEN");
  if (xsrfToken) headers.set("X-XSRF-TOKEN", decodeURIComponent(xsrfToken));

  return fetch(path, { ...options, headers, credentials: "include" });
}

type ErrorPayload = { message?: string; errors?: Record<string, string[]> };

async function parseErrorResponse(res: Response): Promise<never> {
  const data: ErrorPayload = await res.json().catch(() => ({}));
  const firstFieldError = data.errors ? Object.values(data.errors)[0]?.[0] : undefined;
  throw new ApiError(firstFieldError ?? data.message ?? "Something went wrong.", res.status, data.errors);
}

export type AuthUser = {
  id: number;
  organization_id: number;
  name: string;
  email: string;
  role: "leader" | "agent";
  status: "active" | "inactive";
  language_preference: string | null;
  organization: {
    id: number;
    name: string;
    display_name: string;
    vertical: string;
  };
};

export async function login(email: string, password: string): Promise<AuthUser> {
  await ensureCsrfCookie();
  const res = await apiFetch("/api/login", {
    method: "POST",
    body: JSON.stringify({ email, password }),
  });
  if (!res.ok) await parseErrorResponse(res);
  const data = await res.json();
  return data.user;
}

export async function logout(): Promise<void> {
  await apiFetch("/api/logout", { method: "POST" });
}

export async function getMe(): Promise<AuthUser | null> {
  const res = await apiFetch("/api/me");
  if (!res.ok) return null;
  const data = await res.json();
  return data.user;
}

async function leaderFetch<T>(path: string, options: RequestInit = {}): Promise<T> {
  const res = await apiFetch(path, options);
  if (!res.ok) await parseErrorResponse(res);
  return res.json();
}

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
};

export type ProductInput = {
  name: string;
  provider_reference?: string | null;
  product_code?: string | null;
  description?: string | null;
  effective_date?: string | null;
};

export async function listProducts(): Promise<Product[]> {
  const data = await leaderFetch<{ products: Product[] }>("/api/leader/products");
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
export type KnowledgeContentType = "product_fact" | "sales_guidance" | "general";

export type KnowledgeVersion = {
  id: number;
  knowledge_item_id: number;
  version_number: number;
  approved_content: string;
  language: string;
  tags: string[];
  question_variations: string | null;
  customer_response_example: string | null;
  content_type: KnowledgeContentType;
  creation_method: string;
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
  content_type?: KnowledgeContentType;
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
};

export async function listKnowledgeItems(filters: KnowledgeItemFilters = {}): Promise<Paginated<KnowledgeItem>> {
  const query = new URLSearchParams();
  if (filters.search) query.set("search", filters.search);
  if (filters.status) query.set("status", filters.status);
  if (filters.category_id) query.set("category_id", String(filters.category_id));
  if (filters.product_id) query.set("product_id", String(filters.product_id));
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

// DOC-1..DOC-3, DOC-8 (docs/prd.md §8.8, docs/adr.md ADR-022).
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
  created_at: string;
  feedback: { feedback_type: MessageFeedbackType } | null;
};

export type Conversation = {
  id: number;
  agent_id: number;
  title: string | null;
  messages_count?: number;
  review_state: "pending" | "reviewed" | null;
  created_at: string;
  updated_at: string;
};

export type ConversationWithMessages = Conversation & { messages: ConversationMessage[] };

export async function listConversations(search?: string): Promise<Paginated<Conversation>> {
  const query = search ? `?search=${encodeURIComponent(search)}` : "";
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

// CHAT-14 (docs/adr.md ADR-023 #11) — null means the org hasn't customized
// it (no Settings UI to do so until Phase 8); callers fall back to a
// platform-default string, never a hardcoded org-specific one.
export async function getComplianceReminder(): Promise<string | null> {
  const data = await leaderFetch<{ compliance_reminder_text: string | null }>("/api/system-settings");
  return data.compliance_reminder_text;
}
