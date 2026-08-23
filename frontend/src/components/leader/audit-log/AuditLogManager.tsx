"use client";

import React, { useEffect, useState } from "react";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import Select from "@/components/form/Select";
import {
  Agent,
  ApiError,
  AuditLogEntry,
  AuditLogFilters,
  TeamLeader,
  getAuditLog,
  listAgents,
  listLeaders,
} from "@/lib/api";
import useStaleWhileRefetch from "@/hooks/useStaleWhileRefetch";

// Best-effort, readable label per auditable model — falls back to a plain
// "#{id}" when the target was deleted or has none of these fields.
function auditableLabel(entry: AuditLogEntry): string {
  const target = entry.auditable;
  if (!target) return `#${entry.auditable_id} (deleted)`;
  return (target.title as string) ?? (target.question_text as string) ?? (target.reason as string) ?? `#${entry.auditable_id}`;
}

function actionColor(action: string): "success" | "warning" | "error" | "light" | "info" {
  if (["created", "published", "resolved_via_publish", "resolved_without_knowledge", "restored"].includes(action)) return "success";
  if (["archived", "unpublished", "rejected", "deleted", "discarded_draft"].includes(action)) return "error";
  if (["edited", "assigned", "merged", "reviewed"].includes(action)) return "warning";
  return "light";
}

const INITIAL_DATA = {
  logs: [] as AuditLogEntry[],
  lastPage: 1,
  filters: { actions: [], entity_types: [] } as AuditLogFilters,
};

export default function AuditLogManager() {
  const [users, setUsers] = useState<{ id: number; name: string }[]>([]);
  const [page, setPage] = useState(1);

  const [actionFilter, setActionFilter] = useState("");
  const [entityTypeFilter, setEntityTypeFilter] = useState("");
  const [userFilter, setUserFilter] = useState("");

  useEffect(() => {
    Promise.all([listLeaders(), listAgents()])
      .then(([leaders, agents]: [TeamLeader[], Agent[]]) => {
        setUsers([...leaders, ...agents].map((u) => ({ id: u.id, name: u.name })));
      })
      .catch(() => setUsers([]));
  }, []);

  const {
    data: { logs, lastPage, filters },
    isLoading,
    isRefetching,
    error,
  } = useStaleWhileRefetch(
    async () => {
      const { audit_logs, filters } = await getAuditLog({
        page,
        action: actionFilter || undefined,
        entity_type: entityTypeFilter || undefined,
        user_id: userFilter ? Number(userFilter) : undefined,
      });
      return { logs: audit_logs.data, lastPage: audit_logs.last_page, filters };
    },
    [page, actionFilter, entityTypeFilter, userFilter],
    INITIAL_DATA,
    (err) => (err instanceof ApiError ? err.message : "Unable to load the audit log.")
  );

  function resetToFirstPage(setter: (value: string) => void) {
    return (value: string) => {
      setter(value);
      setPage(1);
    };
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3 rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="min-w-[160px]">
          <Select
            options={[{ value: "", label: "All actions" }, ...filters.actions.map((a) => ({ value: a, label: a }))]}
            defaultValue=""
            onChange={resetToFirstPage(setActionFilter)}
          />
        </div>
        <div className="min-w-[160px]">
          <Select
            options={[{ value: "", label: "All entity types" }, ...filters.entity_types]}
            defaultValue=""
            onChange={resetToFirstPage(setEntityTypeFilter)}
          />
        </div>
        <div className="min-w-[160px]">
          <Select
            options={[{ value: "", label: "All team members" }, ...users.map((u) => ({ value: String(u.id), label: u.name }))]}
            defaultValue=""
            onChange={resetToFirstPage(setUserFilter)}
          />
        </div>
      </div>

      {error && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {error}
        </div>
      )}

      <div className="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        {/* Desktop/tablet: table. ADR-067: lg:1024px split-point, not md:768px. */}
        <div className="hidden lg:block">
          <DataTableContainer bordered={false}>
            {isLoading ? (
              <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
                {Array.from({ length: 4 }).map((_, i) => (
                  <div key={i} className="flex gap-5 px-5 py-4">
                    {Array.from({ length: 4 }).map((__, j) => (
                      <div
                        key={j}
                        className="h-4 animate-pulse flex-1 rounded bg-gray-200 dark:bg-white/[0.06]"
                        style={{ flexBasis: j === 0 ? "40%" : "15%" }}
                      />
                    ))}
                  </div>
                ))}
              </div>
            ) : (
              <DataTable
                value={logs}
                className={isRefetching ? "opacity-60" : ""}
                paginator
                rows={10}
                rowsPerPageOptions={[10, 25, 50]}
                emptyMessage={
                  <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No audit log entries match these filters.
                  </div>
                }
              >
                <Column
                  field="created_at"
                  header="When"
                  sortable
                  headerClassName={STICKY_FIRST_COL_CLASS}
                  bodyClassName={STICKY_FIRST_COL_CLASS}
                  body={(entry: AuditLogEntry) => (
                    <span className="whitespace-nowrap text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                      {new Date(entry.created_at).toLocaleString()}
                    </span>
                  )}
                />
                <Column
                  field="user.name"
                  header="Team member"
                  sortable
                  body={(entry: AuditLogEntry) => (
                    <span className="whitespace-nowrap text-gray-700 text-theme-sm dark:text-obsidian-on-surface-variant">
                      {entry.user?.name ?? "—"}
                    </span>
                  )}
                />
                <Column
                  field="action"
                  header="Action"
                  sortable
                  body={(entry: AuditLogEntry) => (
                    <Badge size="sm" color={actionColor(entry.action)}>{entry.action.replace(/_/g, " ")}</Badge>
                  )}
                />
                <Column
                  field="auditable_type"
                  header="Entity"
                  headerClassName={STICKY_LAST_COL_CLASS}
                  bodyClassName={STICKY_LAST_COL_CLASS}
                  body={(entry: AuditLogEntry) => (
                    <>
                      <span className="text-theme-xs text-gray-400 dark:text-obsidian-on-surface-variant">
                        {entry.auditable_type.split("\\").pop()}
                      </span>{" "}
                      {auditableLabel(entry)}
                    </>
                  )}
                />
              </DataTable>
            )}
          </DataTableContainer>
        </div>

        {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
        <div className={`space-y-3 p-4 lg:hidden ${isRefetching ? "opacity-60" : ""}`}>
          {isLoading &&
            Array.from({ length: 3 }).map((_, i) => (
              <div key={i} className="h-20 animate-pulse rounded-lg border border-gray-200 dark:border-obsidian-outline-variant" />
            ))}
          {!isLoading && logs.length === 0 && (
            <p className="rounded-lg border border-gray-200 px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant">
              No audit log entries match these filters.
            </p>
          )}
          {logs.map((entry) => (
            <div key={entry.id} className="rounded-lg border border-gray-200 p-4 dark:border-obsidian-outline-variant">
              <div className="flex items-start justify-between gap-3">
                <span className="text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">{entry.user?.name ?? "—"}</span>
                <Badge size="sm" color={actionColor(entry.action)}>{entry.action.replace(/_/g, " ")}</Badge>
              </div>
              <p className="mt-1 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                <span className="text-theme-xs text-gray-400 dark:text-obsidian-on-surface-variant">
                  {entry.auditable_type.split("\\").pop()}
                </span>{" "}
                {auditableLabel(entry)}
              </p>
              <p className="mt-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                {new Date(entry.created_at).toLocaleString()}
              </p>
            </div>
          ))}
        </div>

        {lastPage > 1 && (
          <div className="flex items-center justify-between border-t border-gray-100 px-5 py-3 dark:border-obsidian-outline-variant">
            <Button size="sm" variant="outline" onClick={() => setPage((p) => Math.max(1, p - 1))} disabled={page <= 1}>
              Previous
            </Button>
            <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">Page {page} of {lastPage}</span>
            <Button size="sm" variant="outline" onClick={() => setPage((p) => Math.min(lastPage, p + 1))} disabled={page >= lastPage}>
              Next
            </Button>
          </div>
        )}
      </div>
    </div>
  );
}
