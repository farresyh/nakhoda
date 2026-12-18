import { MAJESTIC_ACP_MODULE } from "@/lib/tools/majesticAcpAccess";
import type { CredentialDelivery } from "./credentialDelivery";
import { ApiError } from "./client";
import { leaderFetch } from "./helpers";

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
  service_period_billing?: boolean; // Platform detail capability; absent on legacy backend.
  knowledge_sharing_group_id: number | null;
  enabled_modules: string[] | null;
  created_at: string;
};

// Date-only coverage computed from recorded periods in Malaysia time. It is not
// the stored subscription status and never determines access.
export type SubscriptionCoverage = {
  status: "paid" | "due_soon" | "overdue" | "gap" | "upcoming" | "trial" | "trial_ended" | "no_payment";
  paid_through: string | null;
  next_period_start: string | null;
  trial_ends_on: string | null;
};

export type PlatformOrganizationListRow = PlatformOrganization & {
  // Optional during a rolling deploy with the older list API.
  billing_coverage?: SubscriptionCoverage;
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
  acp_assignment?: { assigned: boolean; revision: number };
};

export type SubscriptionPayment = {
  effect?: { state: "scheduled" | "applied" | "history" | "review" } | null;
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

export async function createPlatformOrganization(
  input: CreatePlatformOrganizationInput
): Promise<{ organization: PlatformOrganization; leader: { id: number; name: string; email: string }; credential_delivery?: CredentialDelivery }> {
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

export async function setLeaderAcpAssignment(
  organizationId: number, userId: number, sharingGroupId: number, expectedRevision: number, assigned: boolean,
): Promise<NonNullable<PlatformOrgUser["acp_assignment"]>> {
  const data = await leaderFetch<{ acp_assignment: NonNullable<PlatformOrgUser["acp_assignment"]> }>(
    `/api/platform/organizations/${organizationId}/users/${userId}/acp-assignment`, {
      method: "PUT",
      body: JSON.stringify({ sharing_group_id: sharingGroupId, expected_revision: expectedRevision, assigned }),
    },
  );
  return data.acp_assignment;
}

export async function resetPlatformUserPassword(id: number): Promise<{ user: PlatformOrgUser; credential_delivery?: CredentialDelivery }> {
  return leaderFetch<{ user: PlatformOrgUser; credential_delivery?: CredentialDelivery }>(`/api/platform/users/${id}/reset-password`, {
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
  MAJESTIC_ACP_MODULE,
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
// separate from the organization directory —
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
