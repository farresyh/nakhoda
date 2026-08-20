"use client";

import { useEffect, useState } from "react";
import { useSearchParams } from "next/navigation";
import BuilderChat, { BuilderChatConfig } from "./BuilderChat";
import BuilderModeSelectModal, { BuilderMode } from "./BuilderModeSelectModal";
import {
  ApiError,
  generateKnowledgeBuilderDraft,
  generateScenarioBuilderDraft,
  getConversation,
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
 * docs/adr.md ADR-071 #1/#2 — "Teach the Assistant" entry point. A brand
 * new conversation (no `?conversation=`) shows the mode-select popup first;
 * resuming an existing one (`?conversation={id}`) skips the popup and
 * reads the mode straight off that conversation's own `mode` column —
 * never re-asked, mirrors the invariant that `conversations.mode` is fixed
 * at creation.
 */
export default function TeachTheAssistantClient() {
  const searchParams = useSearchParams();
  const conversationParam = searchParams.get("conversation");

  const [mode, setMode] = useState<BuilderMode | null>(null);
  const [isResolving, setIsResolving] = useState(Boolean(conversationParam));
  const [resolveError, setResolveError] = useState<string | null>(null);

  useEffect(() => {
    if (!conversationParam) return;
    getConversation(Number(conversationParam))
      .then((conversation) => {
        setMode(conversation.mode === "scenario_builder" ? "scenario_builder" : "knowledge_builder");
      })
      .catch((err) => setResolveError(err instanceof ApiError ? err.message : "Unable to load that conversation."))
      .finally(() => setIsResolving(false));
  }, [conversationParam]);

  if (isResolving) return null;

  if (resolveError) {
    return <p className="text-sm text-error-500 dark:text-error-400">{resolveError}</p>;
  }

  if (!mode) {
    return <BuilderModeSelectModal onSelect={setMode} />;
  }

  return <BuilderChat config={mode === "scenario_builder" ? SCENARIO_BUILDER_CONFIG : KNOWLEDGE_BUILDER_CONFIG} />;
}
