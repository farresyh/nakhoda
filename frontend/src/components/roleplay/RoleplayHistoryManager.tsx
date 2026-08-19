"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import Badge from "@/components/ui/badge/Badge";
import { TrendingUp, UserRound } from "lucide-react";
import { ApiError, RoleplaySession, createRoleplaySession, listRoleplaySessions } from "@/lib/api";

const MODE_FILTERS: Array<{ value: "all" | RoleplaySession["mode"]; label: string }> = [
  { value: "all", label: "All modes" },
  { value: "full_scenario", label: "Full Scenario" },
  { value: "on_the_spot", label: "On-the-Spot" },
];

// ADR-039 #8 — session.difficulty is null for on_the_spot sessions; the
// "Harder" ladder only applies to full_scenario sessions that have one.
type Difficulty = NonNullable<RoleplaySession["difficulty"]>;
const NEXT_DIFFICULTY: Record<Difficulty, Difficulty> = {
  easy: "medium",
  medium: "hard",
  hard: "hard",
};

/**
 * ROLE-10/11 (docs/prd.md §8.5), docs/adr.md ADR-026 #2. Repeat/Repeat
 * Harder both call createRoleplaySession() — the exact same mechanic the
 * scenario page's "Start" button uses — just entered from history instead
 * of from an active session (that's Restart, RoleplaySessionChat's job).
 * Disabled (with an explanation) when roleplay_scenario_id is null — the
 * underlying scenario was deleted since this session ran, so there's
 * nothing left to repeat against.
 */
export default function RoleplayHistoryManager() {
  const router = useRouter();
  const [sessions, setSessions] = useState<RoleplaySession[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);
  const [repeatingId, setRepeatingId] = useState<number | null>(null);
  const [modeFilter, setModeFilter] = useState<"all" | RoleplaySession["mode"]>("all");

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      const result = await listRoleplaySessions();
      setSessions(result.data);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load role-play history.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  async function handleRepeat(session: RoleplaySession, difficulty: Difficulty) {
    if (!session.roleplay_scenario_id || !session.difficulty) return;
    setRepeatingId(session.id);
    setListError(null);
    try {
      const newSession = await createRoleplaySession(session.roleplay_scenario_id, difficulty);
      router.push(`/roleplay/${newSession.id}`);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to start a new session for this scenario.");
      setRepeatingId(null);
    }
  }

  const filteredSessions = modeFilter === "all" ? sessions : sessions.filter((s) => s.mode === modeFilter);

  return (
    <div className="space-y-4">
      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      {/* ADR-033 #6 — mode filter only, no separate high-volume screen (no real usage data yet to justify one). */}
      <div className="flex items-center gap-2">
        {MODE_FILTERS.map((option) => (
          <button
            key={option.value}
            onClick={() => setModeFilter(option.value)}
            className={`rounded-lg px-3 py-1.5 text-theme-xs font-medium ${
              modeFilter === option.value
                ? "bg-brand-500 text-brand-950"
                : "bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant dark:hover:bg-obsidian-surface-container-high"
            }`}
          >
            {option.label}
          </button>
        ))}
      </div>

      {/* ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
              <TableRow>
                <TableCell isHeader className={`px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                  Scenario
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Mode
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Difficulty
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Score
                </TableCell>
                <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {isLoading && <TableSkeletonRows columns={6} />}
              {!isLoading && filteredSessions.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {sessions.length === 0
                      ? "No role-play sessions yet — start one from Sales Role-play."
                      : "No sessions match this mode filter."}
                  </TableCell>
                </TableRow>
              )}
              {filteredSessions.map((session) => (
                <TableRow key={session.id}>
                  <TableCell className={`px-5 py-4 text-start ${STICKY_FIRST_COL_CLASS}`}>
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                      {session.scenario_title ?? "On-the-Spot coaching"}
                    </span>
                    <span className="block text-gray-500 text-theme-xs dark:text-obsidian-on-surface-variant">
                      {session.training_type_name ?? "Coach session"}
                    </span>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    {session.mode === "on_the_spot" ? (
                      <Badge size="sm" color="warning">
                        <UserRound className="mr-1 inline h-3 w-3" />
                        On-the-Spot
                      </Badge>
                    ) : (
                      <Badge size="sm" color="light">Full Scenario</Badge>
                    )}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start capitalize text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {session.difficulty ? session.difficulty : "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge
                      size="sm"
                      color={session.status === "active" ? "warning" : session.status === "ended" ? "success" : "light"}
                    >
                      {session.status === "active" ? "In Progress" : session.status === "ended" ? "Ended" : "Abandoned"}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {session.coaching_score !== null ? `${session.coaching_score}/100` : "—"}
                  </TableCell>
                  <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_LAST_COL_CLASS}`}>
                    <div className="flex items-center gap-3">
                      <Link href={`/roleplay/${session.id}`} className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
                        View
                      </Link>
                      {session.status !== "active" && session.mode === "full_scenario" && (
                        session.roleplay_scenario_id && session.difficulty ? (
                          <>
                            <button
                              onClick={() => handleRepeat(session, session.difficulty as Difficulty)}
                              disabled={repeatingId === session.id}
                              className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                            >
                              Repeat
                            </button>
                            {session.difficulty !== "hard" && (
                              <button
                                onClick={() => handleRepeat(session, NEXT_DIFFICULTY[session.difficulty as Difficulty])}
                                disabled={repeatingId === session.id}
                                className="inline-flex items-center gap-1 text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                              >
                                <TrendingUp className="h-3 w-3" />
                                Harder
                              </button>
                            )}
                          </>
                        ) : (
                          <span className="text-gray-400 text-theme-xs dark:text-obsidian-on-surface-variant">Scenario removed</span>
                        )
                      )}
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </DataTableContainer>
      </div>

      {/* Mobile: stacked cards (default pattern, see MASTER.md §11). */}
      <div className="space-y-3 lg:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-28 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && filteredSessions.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            {sessions.length === 0
              ? "No role-play sessions yet — start one from Sales Role-play."
              : "No sessions match this mode filter."}
          </p>
        )}
        {filteredSessions.map((session) => (
          <div
            key={session.id}
            className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                  {session.scenario_title ?? "On-the-Spot coaching"}
                </p>
                <p className="truncate text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                  {session.training_type_name ?? "Coach session"}
                </p>
              </div>
              <Badge
                size="sm"
                color={session.status === "active" ? "warning" : session.status === "ended" ? "success" : "light"}
              >
                {session.status === "active" ? "In Progress" : session.status === "ended" ? "Ended" : "Abandoned"}
              </Badge>
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-2">
              {session.mode === "on_the_spot" ? (
                <Badge size="sm" color="warning">
                  <UserRound className="mr-1 inline h-3 w-3" />
                  On-the-Spot
                </Badge>
              ) : (
                <Badge size="sm" color="light">Full Scenario</Badge>
              )}
              <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                {session.difficulty && <span className="capitalize">{session.difficulty}</span>}
                {session.coaching_score !== null && ` · ${session.coaching_score}/100`}
              </span>
            </div>
            <div className="mt-3 flex items-center gap-4 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
              <Link href={`/roleplay/${session.id}`} className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
                View
              </Link>
              {session.status !== "active" && session.mode === "full_scenario" && (
                session.roleplay_scenario_id && session.difficulty ? (
                  <>
                    <button
                      onClick={() => handleRepeat(session, session.difficulty as Difficulty)}
                      disabled={repeatingId === session.id}
                      className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                    >
                      Repeat
                    </button>
                    {session.difficulty !== "hard" && (
                      <button
                        onClick={() => handleRepeat(session, NEXT_DIFFICULTY[session.difficulty as Difficulty])}
                        disabled={repeatingId === session.id}
                        className="inline-flex items-center gap-1 text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                      >
                        <TrendingUp className="h-3 w-3" />
                        Harder
                      </button>
                    )}
                  </>
                ) : (
                  <span className="text-gray-400 text-theme-xs dark:text-obsidian-on-surface-variant">Scenario removed</span>
                )
              )}
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
