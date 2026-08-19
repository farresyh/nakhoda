import { SupportTicketCategory, SupportTicketPriority, SupportTicketStatus } from "@/lib/api";

// docs/adr.md ADR-070 — shared badge/label mapping between the org-side and
// platform-side list+detail views, so the two never drift apart.
export const STATUS_BADGE: Record<SupportTicketStatus, "light" | "success" | "warning" | "info" | "error" | "primary"> = {
  open: "warning",
  in_progress: "info",
  on_hold: "primary",
  solved: "success",
};

export const STATUS_LABEL: Record<SupportTicketStatus, string> = {
  open: "Open",
  in_progress: "In Progress",
  on_hold: "On Hold",
  solved: "Solved",
};

export const CATEGORY_LABEL: Record<SupportTicketCategory, string> = {
  bug: "Bug",
  feature_request: "Feature Request",
  other: "Other",
};

export const PRIORITY_BADGE: Record<SupportTicketPriority, "light" | "success" | "warning" | "info" | "error" | "primary"> = {
  low: "light",
  medium: "warning",
  high: "error",
};

export const PRIORITY_LABEL: Record<SupportTicketPriority, string> = {
  low: "Low",
  medium: "Medium",
  high: "High",
};

// ADR-070 #7 (corrected) — priority is founder-only and starts unset;
// these two wrap the Records above for the platform-side badge, which is
// the only place priority ever renders as null.
export function priorityLabel(priority: SupportTicketPriority | null): string {
  return priority ? PRIORITY_LABEL[priority] : "Unset";
}

export function priorityBadgeColor(priority: SupportTicketPriority | null): "light" | "success" | "warning" | "info" | "error" | "primary" {
  return priority ? PRIORITY_BADGE[priority] : "light";
}

export function formatFileSize(bytes: number): string {
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)}KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)}MB`;
}
