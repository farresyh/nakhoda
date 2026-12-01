import { leaderFetch, type Paginated } from "./helpers";
import type { UnansweredQuestionStatus } from "./knowledge";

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
