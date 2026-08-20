"use client";

import { useCallback, useEffect, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import BuilderChat, { BuilderChatConfig } from "./BuilderChat";
import BuilderModeSelectModal, { BuilderMode } from "./BuilderModeSelectModal";
import PendingBuilderSessions from "./PendingBuilderSessions";
import {
  ApiError,
  Conversation,
  generateKnowledgeBuilderDraft,
  generateScenarioBuilderDraft,
  getConversation,
  listConversations,
  sendKnowledgeBuilderTurn,
  sendScenarioBuilderTurn,
} from "@/lib/api";

const KNOWLEDGE_BUILDER_CONFIG: BuilderChatConfig = {
  headerTitle: "AI Knowledge Builder",
  headerDescription: "Chat to describe what you want the team to know, then generate a draft to review.",
  emptyStatePlaceholder: "Describe a fact, procedure, or sales talking point you want your team to know.",
  sendTurn: sendKnowledgeBuilderTurn,
  generateDraft: async (conversationId) => {
    const item = await generateKnowledgeBuilderDraft(conversationId);
    return `/leader/knowledge-items/${item.id}/edit`;
  },
};

const SCENARIO_BUILDER_CONFIG: BuilderChatConfig = {
  headerTitle: "Scenario Builder",
  headerDescription: "Chat to describe the situation and difficulty, then generate a draft to review.",
  emptyStatePlaceholder: "Describe the situation, customer personality, and difficulty you want your team to practice against.",
  sendTurn: sendScenarioBuilderTurn,
  // docs/adr.md ADR-071 #4/#6 — the scenario already exists (inactive) by
  // the time this resolves; ?scenario={id} makes RoleplayScenariosManager
  // auto-open Edit for this exact row instead of leaving the leader to
  // find it in the list themselves.
  generateDraft: async (conversationId) => {
    const scenario = await generateScenarioBuilderDraft(conversationId);
    return `/roleplay-scenarios?scenario=${scenario.id}`;
  },
};

/**
 * docs/adr.md ADR-071 #1/#2 — Builder entry point. A brand new conversation
 * (no `?conversation=`) shows the mode-select popup first; resuming an
 * existing one (`?conversation={id}`) skips the popup and reads the mode
 * straight off that conversation's own `mode` column — never re-asked,
 * mirrors the invariant that `conversations.mode` is fixed at creation.
 */
export default function BuilderClient() {
  const searchParams = useSearchParams();
  const router = useRouter();
  const conversationParam = searchParams.get("conversation");

  const [mode, setMode] = useState<BuilderMode | null>(null);
  const [isResolving, setIsResolving] = useState(Boolean(conversationParam));
  const [resolveError, setResolveError] = useState<string | null>(null);

  // ADR-074 #6 — only relevant for a fresh entry (no ?conversation=); null
  // while loading. An empty result skips straight to the mode-select popup
  // (zero added friction for the common case, per Decision #6/#9).
  const [pendingSessions, setPendingSessions] = useState<Conversation[] | null>(null);
  const [showModePicker, setShowModePicker] = useState(false);

  useEffect(() => {
    if (!conversationParam) return;
    getConversation(Number(conversationParam))
      .then((conversation) => {
        setMode(conversation.mode === "scenario_builder" ? "scenario_builder" : "knowledge_builder");
      })
      .catch((err) => setResolveError(err instanceof ApiError ? err.message : "Unable to load that conversation."))
      .finally(() => setIsResolving(false));
  }, [conversationParam]);

  const refreshPendingSessions = useCallback(() => {
    listConversations(undefined, ["knowledge_builder", "scenario_builder"])
      .then((result) => setPendingSessions(result.data))
      .catch(() => setPendingSessions([]));
  }, []);

  useEffect(() => {
    if (conversationParam) return;
    refreshPendingSessions();
  }, [conversationParam, refreshPendingSessions]);

  if (isResolving) return null;

  if (resolveError) {
    return <p className="text-sm text-error-500 dark:text-error-400">{resolveError}</p>;
  }

  if (mode) {
    return <BuilderChat config={mode === "scenario_builder" ? SCENARIO_BUILDER_CONFIG : KNOWLEDGE_BUILDER_CONFIG} />;
  }

  if (pendingSessions === null) return null;

  if (pendingSessions.length > 0 && !showModePicker) {
    return (
      <PendingBuilderSessions
        sessions={pendingSessions}
        onResume={(id) => router.push(`/leader/knowledge-builder?conversation=${id}`)}
        onStartNew={() => setShowModePicker(true)}
        onDeleted={(id) => setPendingSessions((prev) => prev?.filter((s) => s.id !== id) ?? prev)}
      />
    );
  }

  return <BuilderModeSelectModal onSelect={setMode} />;
}
