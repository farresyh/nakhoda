"use client";

import React, { useEffect, useState } from "react";
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import Badge from "@/components/ui/badge/Badge";
import AvatarText from "@/components/ui/avatar/AvatarText";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { ApiError, getLeaderUsage, LeaderUsage, UsagePool, UsagePoolStatus } from "@/lib/api";

// docs/adr.md ADR-032 #2/#7 — fair-use is tracked independently per pool
// (ADR-029 #6), so this reads the same 40% ratio the backend's
// UsageService::FAIR_USE_ALERT_RATIO alerts on, purely for highlighting —
// the actual alert/dedup logic lives server-side, this is display only.
const FAIR_USE_ALERT_RATIO = 0.4;

// docs/adr.md ADR-032 #6 — 99999 is this codebase's internal sentinel for
// "effectively unlimited" (demo/dev orgs, and any org a founder wants
// exempt from enforcement), never a real number a paying tier carries
// (ADR-029 #12's real tiers top out at 500/15). A real custom-tier deal
// can still have its own specific negotiated cap below this threshold —
// that case still shows real numbers, only the sentinel itself is masked.
const UNLIMITED_SENTINEL = 99999;

function statusBadge(status: UsagePoolStatus) {
  if (status === "blocked") return <Badge color="error">Blocked</Badge>;
  if (status === "warning") return <Badge color="warning">Warning (≥80%)</Badge>;
  return <Badge color="success">OK</Badge>;
}

function barColor(status: UsagePoolStatus) {
  if (status === "blocked") return "bg-error-500";
  if (status === "warning") return "bg-warning-500";
  return "bg-success-500";
}

function PoolCard({ title, pool, bypassed }: { title: string; pool: UsagePool; bypassed: boolean }) {
  // docs/adr.md ADR-065 #12 — tier `custom`'s quota columns are NULL, which
  // is "Unlimited" (real null, not a sentinel). Both representations count
  // here: null (custom tier, ADR-044 #11) and the legacy 99999 sentinel
  // (ADR-032 #6 demo/dev). Everything that reads `pool.limit` as a real
  // number is guarded by `!isUnlimited`, so it only ever runs on a number.
  const isUnlimited = pool.limit === null || pool.limit >= UNLIMITED_SENTINEL;
  const pct = bypassed ? 0 : Math.min(100, pool.limit !== null && pool.limit > 0 ? Math.round((pool.used / pool.limit) * 100) : 100);

  return (
    <div className="rounded-lg border border-gray-200 bg-white p-5 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container md:p-6">
      <div className="flex items-center justify-between">
        <h4 className="font-semibold text-gray-800 dark:text-obsidian-on-surface">{title}</h4>
        {bypassed ? (
          <Badge color="info">BYOK — unmetered</Badge>
        ) : isUnlimited ? (
          <Badge color="info">Unlimited</Badge>
        ) : (
          statusBadge(pool.status)
        )}
      </div>
      {!bypassed && pool.limit !== null && pool.limit < UNLIMITED_SENTINEL && (
        <>
          <div className="mt-4 h-2.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-obsidian-surface-container-high">
            <div className={`h-full rounded-full ${barColor(pool.status)}`} style={{ width: `${pct}%` }} />
          </div>
          <p className="mt-2 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
            {pool.used.toLocaleString()} / {pool.limit.toLocaleString()} used this month ({pct}%)
          </p>
        </>
      )}
      {!bypassed && isUnlimited && (
        <p className="mt-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          {pool.used.toLocaleString()} used this month — no pool limit set.
        </p>
      )}
      {bypassed && (
        <p className="mt-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          This organization brings its own API key — usage isn&apos;t metered against a pool.
        </p>
      )}
    </div>
  );
}

export default function UsageManager() {
  const [usage, setUsage] = useState<LeaderUsage | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  async function refresh() {
    setIsLoading(true);
    setError(null);
    try {
      setUsage(await getLeaderUsage());
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to load usage.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  const resetLabel = usage
    ? new Date(usage.reset_at).toLocaleDateString(undefined, { month: "long", day: "numeric" })
    : null;

  // One row per user (agent or leader) who appears in either pool's
  // breakdown — both pools list the same active-user roster
  // (UsageService::userBreakdown), so chat's list is used as the
  // canonical row order.
  const userIds = usage?.pools.chat.users.map((u) => u.agent_id) ?? [];
  const roleplayByUser = new Map(usage?.pools.roleplay.users.map((u) => [u.agent_id, u.used]) ?? []);

  return (
    <div className="space-y-4">
      {error && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {error}
        </div>
      )}

      {isLoading && !usage && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div className="h-32 animate-pulse rounded-lg bg-gray-100 dark:bg-obsidian-surface-container" />
          <div className="h-32 animate-pulse rounded-lg bg-gray-100 dark:bg-obsidian-surface-container" />
        </div>
      )}

      {usage && (
        <>
          <div className="flex items-center justify-between">
            <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
              Tier <span className="font-medium text-gray-700 dark:text-obsidian-on-surface capitalize">{usage.tier}</span> — resets{" "}
              <span className="font-medium text-gray-700 dark:text-obsidian-on-surface">{resetLabel}</span>
            </p>
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <PoolCard title="Knowledge Assistant (Chat)" pool={usage.pools.chat} bypassed={usage.bypassed} />
            <PoolCard title="Sales Role-play" pool={usage.pools.roleplay} bypassed={usage.bypassed} />
          </div>

          <div className="rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
            <div className="border-b border-gray-100 px-5 py-4 dark:border-obsidian-outline-variant">
              <h3 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Usage by team member this month</h3>
              <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                Includes your own usage as leader, not just agents&apos;. Highlighted in amber: used over{" "}
                {FAIR_USE_ALERT_RATIO * 100}% of the team&apos;s pool by themselves.
              </p>
            </div>

            {/* Desktop/tablet: table. ADR-067: lg:1024px split-point, not md:768px. */}
            <div className="hidden lg:block">
              <DataTableContainer bordered={false}>
                <Table>
                  <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
                    <TableRow>
                      <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                        Team member
                      </TableCell>
                      <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                        Chat
                      </TableCell>
                      <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                        Role-play
                      </TableCell>
                    </TableRow>
                  </TableHeader>
                  <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
                    {userIds.length === 0 && (
                      <TableRow>
                        <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                          No active team members yet.
                        </TableCell>
                      </TableRow>
                    )}
                    {usage.pools.chat.users.map((user) => {
                      const roleplayUsed = roleplayByUser.get(user.agent_id) ?? 0;
                      const chatFairUse = usage.pools.chat.limit !== null && usage.pools.chat.limit > 0 && user.used / usage.pools.chat.limit >= FAIR_USE_ALERT_RATIO;
                      const roleplayFairUse =
                        usage.pools.roleplay.limit !== null && usage.pools.roleplay.limit > 0 && roleplayUsed / usage.pools.roleplay.limit >= FAIR_USE_ALERT_RATIO;

                      return (
                        <TableRow key={user.agent_id}>
                          <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_FIRST_COL_CLASS}`}>
                            <div className="flex items-center gap-3">
                              <AvatarText name={user.name} className="h-8 w-8" />
                              <span className="text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">{user.name}</span>
                              {user.role === "leader" && (
                                <Badge size="sm" color="primary">
                                  Leader
                                </Badge>
                              )}
                            </div>
                          </TableCell>
                          <TableCell
                            className={`whitespace-nowrap px-5 py-4 text-start text-theme-sm ${chatFairUse ? "font-semibold text-warning-600 dark:text-warning-400" : "text-gray-700 dark:text-obsidian-on-surface-variant"}`}
                          >
                            {user.used.toLocaleString()}
                          </TableCell>
                          <TableCell
                            className={`whitespace-nowrap px-5 py-4 text-start text-theme-sm ${roleplayFairUse ? "font-semibold text-warning-600 dark:text-warning-400" : "text-gray-700 dark:text-obsidian-on-surface-variant"} ${STICKY_LAST_COL_CLASS}`}
                          >
                            {roleplayUsed.toLocaleString()}
                          </TableCell>
                        </TableRow>
                      );
                    })}
                  </TableBody>
                </Table>
              </DataTableContainer>
            </div>

            {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
            <div className="space-y-3 p-4 lg:hidden">
              {userIds.length === 0 && (
                <p className="rounded-lg border border-gray-200 px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant">
                  No active team members yet.
                </p>
              )}
              {usage.pools.chat.users.map((user) => {
                const roleplayUsed = roleplayByUser.get(user.agent_id) ?? 0;
                const chatFairUse = usage.pools.chat.limit !== null && usage.pools.chat.limit > 0 && user.used / usage.pools.chat.limit >= FAIR_USE_ALERT_RATIO;
                const roleplayFairUse =
                  usage.pools.roleplay.limit !== null && usage.pools.roleplay.limit > 0 && roleplayUsed / usage.pools.roleplay.limit >= FAIR_USE_ALERT_RATIO;

                return (
                  <div key={user.agent_id} className="rounded-lg border border-gray-200 p-4 dark:border-obsidian-outline-variant">
                    <div className="flex items-center gap-3">
                      <AvatarText name={user.name} className="h-8 w-8" />
                      <span className="text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">{user.name}</span>
                      {user.role === "leader" && (
                        <Badge size="sm" color="primary">
                          Leader
                        </Badge>
                      )}
                    </div>
                    <div className="mt-3 flex items-center gap-6 text-theme-sm">
                      <span className={chatFairUse ? "font-semibold text-warning-600 dark:text-warning-400" : "text-gray-700 dark:text-obsidian-on-surface-variant"}>
                        Chat: {user.used.toLocaleString()}
                      </span>
                      <span className={roleplayFairUse ? "font-semibold text-warning-600 dark:text-warning-400" : "text-gray-700 dark:text-obsidian-on-surface-variant"}>
                        Role-play: {roleplayUsed.toLocaleString()}
                      </span>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        </>
      )}
    </div>
  );
}
