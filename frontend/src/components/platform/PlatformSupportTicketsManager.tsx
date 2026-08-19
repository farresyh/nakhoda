"use client";

import React, { useState } from "react";
import Link from "next/link";
import { Ticket, CircleDot, CheckCircle2 } from "lucide-react";
import { Table, TableBody, TableCell, TableHeader, TableRow } from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
import Badge from "@/components/ui/badge/Badge";
import StatCard from "@/components/common/StatCard";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import Select from "@/components/form/Select";
import { ApiError, SupportTicketCategory, SupportTicketCounts, SupportTicketPriority, SupportTicketSummary, listPlatformSupportTickets } from "@/lib/api";
import useStaleWhileRefetch from "@/hooks/useStaleWhileRefetch";
import { CATEGORY_LABEL, PRIORITY_LABEL, STATUS_BADGE, STATUS_LABEL, priorityBadgeColor, priorityLabel } from "@/components/support/supportTicketDisplay";

type Tab = "all" | "open" | "solved";

const INITIAL_DATA = { tickets: [] as SupportTicketSummary[], counts: { total: 0, open: 0, solved: 0 } as SupportTicketCounts };

/**
 * docs/adr.md ADR-070 — founder-side, every org in one list. Cross-org by
 * construction (OrganizationScope no-ops for a platform_admin), same shape
 * as PlatformUsageAnalyticsManager's table pattern. Priority (#7, corrected)
 * is purely a founder triage/filter tool — this is the one place it's ever
 * shown or filterable, org-side never sees it.
 */
export default function PlatformSupportTicketsManager() {
  const [tab, setTab] = useState<Tab>("all");
  const [category, setCategory] = useState<SupportTicketCategory | "">("");
  const [priority, setPriority] = useState<SupportTicketPriority | "">("");

  const {
    data: { tickets, counts },
    isLoading,
    isRefetching,
    error: listError,
  } = useStaleWhileRefetch(
    async () => {
      const result = await listPlatformSupportTickets({
        group: tab === "all" ? undefined : tab,
        category: category || undefined,
        priority: priority || undefined,
      });
      return { tickets: result.tickets.data, counts: result.counts };
    },
    [tab, category, priority],
    INITIAL_DATA,
    (err) => (err instanceof ApiError ? err.message : "Unable to load support tickets.")
  );

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-4 md:grid-cols-3">
        <StatCard icon={<Ticket className="size-6" />} label="Total tickets" value={counts.total} />
        <StatCard icon={<CircleDot className="text-warning-500 size-6" />} label="Open" value={counts.open} />
        <StatCard icon={<CheckCircle2 className="text-success-500 size-6" />} label="Solved" value={counts.solved} />
      </div>

      <div className="rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-obsidian-outline-variant">
          <div>
            <h3 className="text-lg font-semibold text-gray-800 dark:text-obsidian-on-surface">Support Tickets</h3>
            <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Every organization, one queue.</p>
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <div className="flex rounded-lg border border-gray-200 p-0.5 dark:border-obsidian-outline-variant">
              {(["all", "open", "solved"] as Tab[]).map((value) => (
                <button
                  key={value}
                  onClick={() => setTab(value)}
                  className={`rounded-md px-3 py-1.5 text-theme-sm font-medium capitalize transition ${
                    tab === value
                      ? "bg-brand-500 text-brand-950"
                      : "text-gray-500 hover:text-gray-800 dark:text-obsidian-on-surface-variant dark:hover:text-obsidian-on-surface"
                  }`}
                >
                  {value}
                </button>
              ))}
            </div>
            <div className="w-44">
              <Select
                options={(Object.keys(CATEGORY_LABEL) as SupportTicketCategory[]).map((value) => ({ value, label: CATEGORY_LABEL[value] }))}
                placeholder="All categories"
                onChange={(value) => setCategory(value as SupportTicketCategory | "")}
              />
            </div>
            <div className="w-44">
              <Select
                options={(Object.keys(PRIORITY_LABEL) as SupportTicketPriority[]).map((value) => ({ value, label: PRIORITY_LABEL[value] }))}
                placeholder="All priorities"
                onChange={(value) => setPriority(value as SupportTicketPriority | "")}
              />
            </div>
          </div>
        </div>

        {listError && (
          <div className="mx-5 mt-4 rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
            {listError}
          </div>
        )}

        <div className="hidden lg:block">
          <DataTableContainer bordered={false}>
            <Table>
              <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
                <TableRow>
                  <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                    Subject
                  </TableCell>
                  <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                    Organization
                  </TableCell>
                  <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                    Category
                  </TableCell>
                  <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                    Priority
                  </TableCell>
                  <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                    Created
                  </TableCell>
                  <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                    Status
                  </TableCell>
                </TableRow>
              </TableHeader>
              <TableBody className={`divide-y divide-gray-100 dark:divide-obsidian-outline-variant ${isRefetching ? "opacity-60" : ""}`}>
                {isLoading && <TableSkeletonRows columns={6} />}
                {!isLoading && tickets.length === 0 && (
                  <TableRow>
                    <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                      No support tickets.
                    </TableCell>
                  </TableRow>
                )}
                {tickets.map((ticket) => (
                  <TableRow key={ticket.id}>
                    <TableCell className={`px-5 py-4 text-start max-w-md ${STICKY_FIRST_COL_CLASS}`}>
                      <Link href={`/platform/support-tickets/${ticket.id}`} className="block font-medium text-gray-800 text-theme-sm hover:text-brand-800 dark:hover:text-brand-500 dark:text-obsidian-on-surface">
                        {ticket.subject}
                      </Link>
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                      {ticket.creator?.organization?.name ?? "—"}
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                      {CATEGORY_LABEL[ticket.category]}
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                      <Badge size="sm" color={priorityBadgeColor(ticket.priority)}>{priorityLabel(ticket.priority)}</Badge>
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-obsidian-on-surface-variant">
                      {new Date(ticket.created_at).toLocaleDateString()}
                    </TableCell>
                    <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_LAST_COL_CLASS}`}>
                      <Badge size="sm" color={STATUS_BADGE[ticket.status]}>{STATUS_LABEL[ticket.status]}</Badge>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </DataTableContainer>
        </div>

        <div className={`space-y-3 p-4 lg:hidden ${isRefetching ? "opacity-60" : ""}`}>
          {isLoading &&
            Array.from({ length: 3 }).map((_, i) => (
              <div key={i} className="h-24 animate-pulse rounded-lg border border-gray-200 dark:border-obsidian-outline-variant" />
            ))}
          {!isLoading && tickets.length === 0 && (
            <p className="rounded-lg border border-gray-200 px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:text-obsidian-on-surface-variant">
              No support tickets.
            </p>
          )}
          {tickets.map((ticket) => (
            <Link key={ticket.id} href={`/platform/support-tickets/${ticket.id}`} className="block rounded-lg border border-gray-200 p-4 dark:border-obsidian-outline-variant">
              <div className="flex items-start justify-between gap-3">
                <Badge size="sm" color={priorityBadgeColor(ticket.priority)}>{priorityLabel(ticket.priority)}</Badge>
                <Badge size="sm" color={STATUS_BADGE[ticket.status]}>{STATUS_LABEL[ticket.status]}</Badge>
              </div>
              <p className="mt-2 line-clamp-2 font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{ticket.subject}</p>
              <p className="mt-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                {ticket.creator?.organization?.name ?? "—"} · {CATEGORY_LABEL[ticket.category]} · {new Date(ticket.created_at).toLocaleDateString()}
              </p>
            </Link>
          ))}
        </div>
      </div>
    </div>
  );
}
