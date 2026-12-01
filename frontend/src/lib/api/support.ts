import { ApiError } from "./client";
import { leaderFetch, type Paginated } from "./helpers";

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
