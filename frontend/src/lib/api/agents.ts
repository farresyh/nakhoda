import type { CredentialDelivery } from "./credentialDelivery";
import { leaderFetch, type Paginated, type TeamLeader } from "./helpers";
import type { KnowledgeItem, UnansweredQuestionSummary } from "./knowledge";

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
  must_change_password?: boolean;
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

export async function createAgent(input: AgentInput): Promise<{ agent: Agent; credential_delivery?: CredentialDelivery }> {
  return leaderFetch<{ agent: Agent; credential_delivery?: CredentialDelivery }>("/api/leader/agents", {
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

// ADR-111: an own-org agent receives a link. Only the delivery status returns to the operator.
export async function resetAgentPassword(id: number): Promise<{ agent: Agent; credential_delivery?: CredentialDelivery }> {
  return leaderFetch<{ agent: Agent; credential_delivery?: CredentialDelivery }>(`/api/leader/agents/${id}/reset-password`, {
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
