"use client";

import React, { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { RefreshCw } from "lucide-react";
import BarChartOne from "@/components/charts/bar/BarChartOne";
import Badge from "@/components/ui/badge/Badge";
import StatCard from "@/components/common/StatCard";
import {
  AlertIcon,
  ChatIcon,
  DocsIcon,
  FileIcon,
  GroupIcon,
  TaskIcon,
} from "@/icons";
import { ApiError, LeaderDashboard as LeaderDashboardData, getLeaderDashboard } from "@/lib/api";

export default function LeaderDashboard() {
  const [data, setData] = useState<LeaderDashboardData | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const refresh = useCallback(async () => {
    setIsLoading(true);
    setError(null);
    try {
      setData(await getLeaderDashboard());
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to load the dashboard.");
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    refresh();
  }, [refresh]);

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h3 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Dashboard</h3>
        <button
          onClick={refresh}
          disabled={isLoading}
          className="flex items-center gap-1.5 rounded-md border border-gray-200 px-3 py-2 text-theme-xs font-medium text-gray-500 hover:bg-gray-50 disabled:opacity-50 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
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

      {/* DASH-4 Quick Actions */}
      <div className="flex flex-wrap gap-3">
        <QuickAction href="/leader/knowledge-items/new" label="Add Knowledge" />
        <QuickAction href="/leader/knowledge-builder" label="Teach the Assistant" />
        <QuickAction href="/leader/unanswered-questions" label="Review Questions" />
        <QuickAction href="/leader/agents" label="Add Agent" />
      </div>

      {/* DASH-1 counts */}
      <div className="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6 md:gap-6">
        <StatCard icon={<GroupIcon className="size-6" />} label="Active Agents" value={data?.counts.active_agents} loading={isLoading} />
        <StatCard icon={<DocsIcon className="size-6" />} label="Published Knowledge" value={data?.counts.published_knowledge} loading={isLoading} />
        <StatCard icon={<FileIcon className="size-6" />} label="Draft Knowledge" value={data?.counts.draft_knowledge} loading={isLoading} />
        <StatCard icon={<AlertIcon className="size-6" />} label="Pending Questions" value={data?.counts.pending_unanswered_questions} loading={isLoading} />
        <StatCard icon={<ChatIcon className="size-6" />} label="Conversations" value={data?.counts.total_conversations} loading={isLoading} />
        <StatCard icon={<TaskIcon className="size-6" />} label="Role-plays Completed" value={data?.counts.completed_roleplay_sessions} loading={isLoading} />
      </div>

      {/* DASH-3 activity chart */}
      <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
        <h4 className="mb-4 text-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
          Conversations — last 14 days
        </h4>
        {data && (
          <BarChartOne
            categories={data.conversations_per_day.map((d) =>
              new Date(d.date).toLocaleDateString(undefined, { month: "short", day: "numeric" })
            )}
            series={[{ name: "Conversations", data: data.conversations_per_day.map((d) => d.count) }]}
          />
        )}
      </div>

      <div className="grid grid-cols-1 gap-4 md:gap-6 xl:grid-cols-2">
        {/* DASH-2 recent unanswered questions */}
        <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
          <div className="mb-4 flex items-center justify-between">
            <h4 className="text-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
              Pending Unanswered Questions
            </h4>
            <Link href="/leader/unanswered-questions" className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
              View all
            </Link>
          </div>
          <div className="space-y-3">
            {!isLoading && data?.recent_unanswered_questions.length === 0 && (
              <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">No pending questions right now.</p>
            )}
            {data?.recent_unanswered_questions.map((q) => (
              <Link
                key={q.id}
                href={`/leader/unanswered-questions/${q.id}`}
                className="block rounded-lg border border-gray-100 p-3 hover:bg-gray-50 dark:border-obsidian-outline-variant dark:hover:bg-obsidian-surface-container-high"
              >
                <p className="truncate text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
                  {q.question_text}
                </p>
                <p className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  {q.agent?.name ?? "Unknown agent"}
                </p>
              </Link>
            ))}
          </div>
        </div>

        {/* DASH-2 recent knowledge items */}
        <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
          <div className="mb-4 flex items-center justify-between">
            <h4 className="text-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
              Recently Updated Knowledge
            </h4>
            <Link href="/leader/knowledge-items" className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
              View all
            </Link>
          </div>
          <div className="space-y-3">
            {!isLoading && data?.recent_knowledge_items.length === 0 && (
              <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">No knowledge items yet.</p>
            )}
            {data?.recent_knowledge_items.map((item) => (
              <Link
                key={item.id}
                href={`/leader/knowledge-items/${item.id}/edit`}
                className="flex items-center justify-between rounded-lg border border-gray-100 p-3 hover:bg-gray-50 dark:border-obsidian-outline-variant dark:hover:bg-obsidian-surface-container-high"
              >
                <span className="truncate text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
                  {item.title}
                </span>
                <Badge size="sm" color={item.status === "published" ? "success" : item.status === "draft" ? "light" : "warning"}>
                  {item.status}
                </Badge>
              </Link>
            ))}
          </div>
        </div>
      </div>

      {/* DASH-3 category breakdown — list, not a chart (categorical, not a trend) */}
      <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
        <h4 className="mb-4 text-base font-semibold text-gray-800 dark:text-obsidian-on-surface">
          Unanswered Questions by Category
        </h4>
        {!isLoading && data?.category_breakdown.length === 0 && (
          <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">No categorized questions yet.</p>
        )}
        <div className="space-y-2">
          {data?.category_breakdown.map((row) => (
            <div key={row.category_id} className="flex items-center justify-between text-theme-sm">
              <span className="text-gray-700 dark:text-obsidian-on-surface-variant">{row.category_name}</span>
              <span className="font-medium text-gray-800 dark:text-obsidian-on-surface">{row.count}</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}

function QuickAction({
  href,
  label,
  disabled,
  title,
}: {
  href?: string;
  label: string;
  disabled?: boolean;
  title?: string;
}) {
  const className =
    "inline-flex min-h-11 items-center rounded-md border border-gray-200 bg-white px-4 py-2.5 text-theme-sm font-medium text-gray-700 shadow-theme-xs hover:bg-gray-50 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high";

  if (disabled || !href) {
    return (
      <span className={`${className} cursor-not-allowed opacity-50`} title={title}>
        {label}
      </span>
    );
  }

  return (
    <Link href={href} className={className}>
      {label}
    </Link>
  );
}
