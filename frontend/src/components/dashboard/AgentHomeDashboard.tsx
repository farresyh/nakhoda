"use client";

import React, { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { RefreshCw, Zap } from "lucide-react";
import Button from "@/components/ui/button/Button";
import Badge from "@/components/ui/badge/Badge";
import { useAuth } from "@/context/AuthContext";
import { AlertIcon, BellIcon, ChatIcon, PaperPlaneIcon, TaskIcon } from "@/icons";
import { AgentDashboard as AgentDashboardData, ApiError, createOnTheSpotSession, getAgentDashboard } from "@/lib/api";

// HOME-3 — hardcoded default array shown whenever the org hasn't
// customized system_settings.quick_start_prompts (docs/adr.md ADR-028 #17,
// same "null = platform default" pattern as compliance_reminder_text /
// both similarity thresholds). No Settings UI to edit this until Phase 8.
const DEFAULT_QUICK_START_PROMPTS = [
  "How do I explain the waiting period to a customer?",
  "What's the difference between our two most popular plans?",
  "A customer says our premium is too expensive — how should I respond?",
  "What documents does a customer need to submit a claim?",
];

export default function AgentHomeDashboard() {
  const { user } = useAuth();
  const router = useRouter();
  const [data, setData] = useState<AgentDashboardData | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [isStartingOnTheSpot, setIsStartingOnTheSpot] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const refresh = useCallback(async () => {
    setIsLoading(true);
    setError(null);
    try {
      setData(await getAgentDashboard());
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to load the dashboard.");
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    refresh();
  }, [refresh]);

  // ADR-039 #1 — one-click On-the-Spot entry from the dashboard, same as
  // the scenarios page button: the AI coach asks the situation directly.
  async function handleStartOnTheSpot() {
    if (isStartingOnTheSpot) return;
    setIsStartingOnTheSpot(true);
    setError(null);
    try {
      const session = await createOnTheSpotSession();
      router.push(`/roleplay/${session.id}`);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to start an On-the-Spot session.");
      setIsStartingOnTheSpot(false);
    }
  }

  const prompts = data?.quick_start_prompts?.length ? data.quick_start_prompts : DEFAULT_QUICK_START_PROMPTS;

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div>
          <h3 className="text-lg font-semibold text-gray-800 dark:text-white/90">
            Welcome back{user?.name ? `, ${user.name.split(" ")[0]}` : ""}
          </h3>
          <p className="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">
            Ask the Knowledge Assistant anything, or pick up where you left off.
          </p>
        </div>
        <button
          onClick={refresh}
          disabled={isLoading}
          className="flex items-center gap-1.5 rounded-lg border border-gray-200 px-3 py-2 text-theme-xs font-medium text-gray-500 hover:bg-gray-50 disabled:opacity-50 dark:border-white/[0.05] dark:text-gray-400 dark:hover:bg-white/[0.03]"
          aria-label="Refresh dashboard"
        >
          <RefreshCw className={`size-3.5 ${isLoading ? "animate-spin" : ""}`} />
          Refresh
        </button>
      </div>

      {error && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {error}
        </div>
      )}

      {/* Start-chat CTA + HOME-3 quick-start prompts */}
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-white/[0.05] dark:bg-white/[0.03] md:p-6">
        <div className="mb-4 flex items-center justify-between">
          <h4 className="text-base font-semibold text-gray-800 dark:text-white/90">Knowledge Assistant</h4>
          <Link href="/chat">
            <Button size="sm" startIcon={<ChatIcon className="size-4" />}>
              Start Chat
            </Button>
          </Link>
        </div>
        <div className="flex flex-wrap gap-2">
          {prompts.map((prompt) => (
            <Link
              key={prompt}
              href={`/chat?prompt=${encodeURIComponent(prompt)}`}
              className="rounded-full border border-gray-200 px-3 py-1.5 text-theme-xs text-gray-600 hover:bg-gray-50 dark:border-white/[0.05] dark:text-gray-300 dark:hover:bg-white/[0.05]"
            >
              {prompt}
            </Link>
          ))}
        </div>
      </div>

      {/* ADR-039 #1 — On-the-Spot coach, one-click: the AI coach asks the
          situation, no scenario/form selection. */}
      <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-white/[0.05] dark:bg-white/[0.03] md:p-6">
        <div className="mb-4 flex items-center justify-between">
          <div>
            <h4 className="text-base font-semibold text-gray-800 dark:text-white/90">On-the-Spot Coaching</h4>
            <p className="mt-1 text-theme-xs text-gray-500 dark:text-gray-400">
              Just finished a call with a customer? Get a better reply for the situation you faced.
            </p>
          </div>
          <Button
            size="sm"
            variant="outline"
            startIcon={<Zap className="h-4 w-4" />}
            onClick={handleStartOnTheSpot}
            disabled={isStartingOnTheSpot}
          >
            {isStartingOnTheSpot ? "Starting…" : "On-the-Spot"}
          </Button>
        </div>
      </div>

      {/* HOME-6 pending questions + HOME-5 notifications */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 md:gap-6">
        <Link
          href="/chat/history"
          className="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-5 hover:bg-gray-50 dark:border-white/[0.05] dark:bg-white/[0.03] dark:hover:bg-white/[0.05] md:p-6"
        >
          <div className="flex items-center justify-center w-12 h-12 bg-gray-100 rounded-xl dark:bg-gray-800">
            <AlertIcon className="size-6 text-gray-800 dark:text-white/90" />
          </div>
          <div>
            <span className="text-sm text-gray-500 dark:text-gray-400">Questions awaiting your leader&apos;s review</span>
            <h4 className="mt-1 font-bold text-gray-800 text-title-sm dark:text-white/90">
              {isLoading ? "—" : (data?.pending_questions_count ?? 0)}
            </h4>
          </div>
        </Link>

        <div className="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-5 dark:border-white/[0.05] dark:bg-white/[0.03] md:p-6">
          <div className="flex items-center justify-center w-12 h-12 bg-gray-100 rounded-xl dark:bg-gray-800">
            <BellIcon className="size-6 text-gray-800 dark:text-white/90" />
          </div>
          <div>
            <span className="text-sm text-gray-500 dark:text-gray-400">Unread notifications</span>
            <h4 className="mt-1 font-bold text-gray-800 text-title-sm dark:text-white/90">
              {isLoading ? "—" : (data?.unread_notifications_count ?? 0)}
            </h4>
          </div>
        </div>
      </div>

      {/* HOME-4 recent activity */}
      <div className="grid grid-cols-1 gap-4 md:gap-6 xl:grid-cols-2">
        <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-white/[0.05] dark:bg-white/[0.03] md:p-6">
          <div className="mb-4 flex items-center justify-between">
            <h4 className="text-base font-semibold text-gray-800 dark:text-white/90">Recent Conversations</h4>
            <Link href="/chat/history" className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
              View all
            </Link>
          </div>
          <div className="space-y-3">
            {!isLoading && data?.recent_conversations.length === 0 && (
              <p className="text-theme-sm text-gray-500 dark:text-gray-400">
                No conversations yet — <Link href="/chat" className="text-brand-800 dark:text-brand-500 hover:underline">start one</Link>.
              </p>
            )}
            {data?.recent_conversations.map((c) => (
              <Link
                key={c.id}
                href={`/chat?conversation=${c.id}`}
                className="flex items-center gap-3 rounded-lg border border-gray-100 p-3 hover:bg-gray-50 dark:border-white/[0.05] dark:hover:bg-white/[0.03]"
              >
                <PaperPlaneIcon className="size-4 shrink-0 text-gray-400" />
                <span className="truncate text-theme-sm font-medium text-gray-800 dark:text-white/90">
                  {c.title ?? "Untitled conversation"}
                </span>
              </Link>
            ))}
          </div>
        </div>

        <div className="rounded-xl border border-gray-200 bg-white p-5 dark:border-white/[0.05] dark:bg-white/[0.03] md:p-6">
          <div className="mb-4 flex items-center justify-between">
            <h4 className="text-base font-semibold text-gray-800 dark:text-white/90">Recent Role-plays</h4>
            <Link href="/roleplay/history" className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
              View all
            </Link>
          </div>
          <div className="space-y-3">
            {!isLoading && data?.recent_roleplay_sessions.length === 0 && (
              <p className="text-theme-sm text-gray-500 dark:text-gray-400">
                No role-play sessions yet — <Link href="/roleplay-scenarios" className="text-brand-800 dark:text-brand-500 hover:underline">pick a scenario</Link>.
              </p>
            )}
            {data?.recent_roleplay_sessions.map((s) => (
              <Link
                key={s.id}
                href={`/roleplay/${s.id}`}
                className="flex items-center justify-between gap-3 rounded-lg border border-gray-100 p-3 hover:bg-gray-50 dark:border-white/[0.05] dark:hover:bg-white/[0.03]"
              >
                <span className="flex items-center gap-3 truncate">
                  <TaskIcon className="size-4 shrink-0 text-gray-400" />
                  <span className="truncate text-theme-sm font-medium text-gray-800 dark:text-white/90">
                    {s.scenario_title ?? "On-the-Spot coaching"}
                  </span>
                </span>
                <div className="flex shrink-0 items-center gap-2">
                  {s.coaching_score !== null && (
                    <span className="text-theme-xs text-gray-500 dark:text-gray-400">{s.coaching_score}/100</span>
                  )}
                  <Badge size="sm" color={s.status === "ended" ? "success" : s.status === "active" ? "info" : "light"}>
                    {s.status}
                  </Badge>
                </div>
              </Link>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
