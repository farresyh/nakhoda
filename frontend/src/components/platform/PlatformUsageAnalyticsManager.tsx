"use client";

import React, { useEffect, useState } from "react";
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
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import { ChevronDownIcon, DollarLineIcon } from "@/icons";
import {
  ApiError,
  UsageAnalyticsCostBreakdownRow,
  UsageAnalyticsDetail,
  UsageAnalyticsRow,
  getUsageAnalyticsDetail,
  listUsageAnalytics,
} from "@/lib/api";

const TIER_LABELS: Record<string, string> = { "1": "Tier 1", "2": "Tier 2", "3": "Tier 3", custom: "Unlimited" };

// A second, separate analytics view from the chat/roleplay activity-count
// table above — that table stays untouched. This is "which feature is
// actually driving cost" (docs/adr.md ADR-069 #4), split by every purpose
// llm_usage_logs.purpose supports, not just chat/roleplay.
const PURPOSE_LABELS: Record<UsageAnalyticsCostBreakdownRow["purpose"], string> = {
  chat: "Chat",
  roleplay_turn: "Role-play",
  coaching: "Coaching report",
  transcription_short: "Transcription (short)",
  transcription_long: "Transcription (long)",
  knowledge_builder: "Knowledge Builder",
};

// docs/adr.md ADR-069 #5 — an estimate can be a fraction of a cent at this
// call volume; a plain 2-decimal currency formatter would round everything
// under a cent down to "$0.00" and make the column useless.
function formatUsd(amount: number): string {
  return `$${amount.toFixed(amount < 1 ? 4 : 2)}`;
}

// docs/adr.md ADR-069 #2 — date-range report, deliberately NOT the
// calendar-month window UsageService's quota-enforcement side uses (a
// trial org's window starts mid-month, not the 1st). "Applied" range is
// what the table/drill-down actually reflect; the input fields are a draft
// until "Apply" is pressed, so a half-typed date never triggers a fetch.
export default function PlatformUsageAnalyticsManager() {
  const [rows, setRows] = useState<UsageAnalyticsRow[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

  const [appliedFrom, setAppliedFrom] = useState<string | undefined>(undefined);
  const [appliedTo, setAppliedTo] = useState<string | undefined>(undefined);
  const [draftFrom, setDraftFrom] = useState("");
  const [draftTo, setDraftTo] = useState("");

  const [expandedOrgId, setExpandedOrgId] = useState<number | null>(null);
  const [detailByOrg, setDetailByOrg] = useState<Record<number, UsageAnalyticsDetail>>({});
  const [detailLoadingOrgId, setDetailLoadingOrgId] = useState<number | null>(null);
  const [detailError, setDetailError] = useState<string | null>(null);

  const { isOpen: isCostModalOpen, openModal: openCostModal, closeModal: closeCostModal } = useModal();
  const [costModalOrgId, setCostModalOrgId] = useState<number | null>(null);

  async function refresh(from?: string, to?: string) {
    setIsLoading(true);
    setListError(null);
    try {
      const data = await listUsageAnalytics({ from, to });
      setRows(data.organizations);
      setAppliedFrom(data.from);
      setAppliedTo(data.to);
      setDraftFrom(data.from);
      setDraftTo(data.to);
      // A new range invalidates any previously fetched per-agent breakdown.
      setDetailByOrg({});
      setExpandedOrgId(null);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load usage analytics.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  function applyRange() {
    refresh(draftFrom || undefined, draftTo || undefined);
  }

  async function ensureDetailLoaded(organizationId: number) {
    if (detailByOrg[organizationId]) return;

    setDetailError(null);
    setDetailLoadingOrgId(organizationId);
    try {
      const detail = await getUsageAnalyticsDetail(organizationId, { from: appliedFrom, to: appliedTo });
      setDetailByOrg((prev) => ({ ...prev, [organizationId]: detail }));
    } catch (err) {
      setDetailError(err instanceof ApiError ? err.message : "Unable to load this organization's breakdown.");
    } finally {
      setDetailLoadingOrgId(null);
    }
  }

  function toggleExpand(organizationId: number) {
    if (expandedOrgId === organizationId) {
      setExpandedOrgId(null);
      return;
    }
    setExpandedOrgId(organizationId);
    ensureDetailLoaded(organizationId);
  }

  function openCostDetails(organizationId: number, event: React.MouseEvent) {
    event.stopPropagation();
    setCostModalOrgId(organizationId);
    openCostModal();
    ensureDetailLoaded(organizationId);
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-4 rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="flex flex-wrap items-end gap-3">
          <div>
            <Label htmlFor="usage-from">From</Label>
            <Input id="usage-from" type="date" value={draftFrom} onChange={(e) => setDraftFrom(e.target.value)} />
          </div>
          <div>
            <Label htmlFor="usage-to">To</Label>
            <Input id="usage-to" type="date" value={draftTo} onChange={(e) => setDraftTo(e.target.value)} />
          </div>
          <Button size="sm" onClick={applyRange} disabled={isLoading}>
            Apply
          </Button>
        </div>
        {appliedFrom && appliedTo && (
          <p className="text-theme-xs text-gray-400 dark:text-obsidian-outline">
            Showing {appliedFrom} to {appliedTo}
          </p>
        )}
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      {/* ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
              <TableRow>
                <TableCell isHeader className={`px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_FIRST_COL_CLASS}`}>
                  Organization
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Tier
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Chat
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Role-play
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Tokens
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Est. Cost
                </TableCell>
                <TableCell isHeader className={`whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant ${STICKY_LAST_COL_CLASS}`}>
                  {""}
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {isLoading && <TableSkeletonRows columns={7} />}
              {!isLoading && rows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={7} className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No organizations yet.
                  </TableCell>
                </TableRow>
              )}
              {rows.map((row) => (
                <React.Fragment key={row.organization_id}>
                  <TableRow className="cursor-pointer" onClick={() => toggleExpand(row.organization_id)}>
                    <TableCell className={`px-5 py-4 text-start ${STICKY_FIRST_COL_CLASS}`}>
                      <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{row.name}</span>
                      <span className="block text-theme-xs text-gray-400 dark:text-obsidian-outline">{row.code}</span>
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                      {TIER_LABELS[row.tier] ?? row.tier}
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                      {row.chat_count.toLocaleString()}
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                      {row.roleplay_count.toLocaleString()}
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                      {row.total_tokens.toLocaleString()}
                    </TableCell>
                    <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                      {formatUsd(row.estimated_cost_usd)}
                    </TableCell>
                    <TableCell className={`whitespace-nowrap px-5 py-4 text-start ${STICKY_LAST_COL_CLASS}`}>
                      <div className="flex items-center gap-3">
                        <button
                          type="button"
                          onClick={(e) => openCostDetails(row.organization_id, e)}
                          className="flex items-center gap-1 text-theme-xs font-medium text-brand-500 hover:underline dark:text-brand-400"
                        >
                          <DollarLineIcon className="h-3.5 w-3.5" />
                          Details
                        </button>
                        <ChevronDownIcon
                          className={`h-4 w-4 text-gray-400 transition-transform dark:text-obsidian-outline ${expandedOrgId === row.organization_id ? "rotate-180" : ""}`}
                        />
                      </div>
                    </TableCell>
                  </TableRow>
                  {expandedOrgId === row.organization_id && (
                    <TableRow>
                      <TableCell colSpan={7} className="bg-gray-50 px-5 py-4 dark:bg-obsidian-surface-container-high">
                        <AgentBreakdown
                          detail={detailByOrg[row.organization_id]}
                          isLoading={detailLoadingOrgId === row.organization_id}
                          error={detailError}
                        />
                      </TableCell>
                    </TableRow>
                  )}
                </React.Fragment>
              ))}
            </TableBody>
          </Table>
        </DataTableContainer>
      </div>

      {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
      <div className="space-y-3 lg:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-20 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && rows.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            No organizations yet.
          </p>
        )}
        {rows.map((row) => (
          <div key={row.organization_id} className="rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
            <button
              type="button"
              onClick={() => toggleExpand(row.organization_id)}
              className="flex w-full items-center justify-between gap-4 p-4 text-left"
            >
              <div>
                <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{row.name}</span>
                <span className="block text-theme-xs text-gray-400 dark:text-obsidian-outline">
                  {row.code} — {TIER_LABELS[row.tier] ?? row.tier}
                </span>
                <span className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-theme-sm text-gray-700 dark:text-obsidian-on-surface-variant">
                  <span>Chat: {row.chat_count.toLocaleString()}</span>
                  <span>Role-play: {row.roleplay_count.toLocaleString()}</span>
                  <span>Tokens: {row.total_tokens.toLocaleString()}</span>
                  <span>Est. Cost: {formatUsd(row.estimated_cost_usd)}</span>
                </span>
              </div>
              <ChevronDownIcon
                className={`h-4 w-4 shrink-0 text-gray-400 transition-transform dark:text-obsidian-outline ${expandedOrgId === row.organization_id ? "rotate-180" : ""}`}
              />
            </button>
            <div className="border-t border-gray-100 px-4 py-2 dark:border-obsidian-outline-variant">
              <button
                type="button"
                onClick={(e) => openCostDetails(row.organization_id, e)}
                className="flex items-center gap-1 text-theme-xs font-medium text-brand-500 hover:underline dark:text-brand-400"
              >
                <DollarLineIcon className="h-3.5 w-3.5" />
                Cost breakdown Details
              </button>
            </div>
            {expandedOrgId === row.organization_id && (
              <div className="border-t border-gray-100 p-4 dark:border-obsidian-outline-variant">
                <AgentBreakdown
                  detail={detailByOrg[row.organization_id]}
                  isLoading={detailLoadingOrgId === row.organization_id}
                  error={detailError}
                />
              </div>
            )}
          </div>
        ))}
      </div>

      <Modal isOpen={isCostModalOpen} onClose={closeCostModal} size="md" className="p-6">
        <h3 className="mb-1 font-semibold text-gray-800 text-theme-lg dark:text-obsidian-on-surface">
          Cost breakdown by purpose
        </h3>
        <p className="mb-4 text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          {costModalOrgId != null && rows.find((r) => r.organization_id === costModalOrgId)?.name}
          {appliedFrom && appliedTo && ` · ${appliedFrom} to ${appliedTo}`}
        </p>
        <CostBreakdown
          detail={costModalOrgId != null ? detailByOrg[costModalOrgId] : undefined}
          isLoading={detailLoadingOrgId === costModalOrgId}
          error={detailError}
        />
      </Modal>
    </div>
  );
}

function AgentBreakdown({
  detail,
  isLoading,
  error,
}: {
  detail: UsageAnalyticsDetail | undefined;
  isLoading: boolean;
  error: string | null;
}) {
  if (isLoading) {
    return <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Loading breakdown…</p>;
  }
  if (error) {
    return <p className="text-theme-sm text-error-600 dark:text-error-400">{error}</p>;
  }
  if (!detail) {
    return null;
  }

  const chatUsers = detail.pools?.chat?.users ?? [];
  const roleplayByAgent = new Map((detail.pools?.roleplay?.users ?? []).map((u) => [u.agent_id, u.used]));

  if (chatUsers.length === 0) {
    return <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">No active team members in this organization.</p>;
  }

  return (
    <div className="space-y-2">
      <p className="text-theme-xs font-medium text-gray-500 dark:text-obsidian-on-surface-variant">Per-agent breakdown</p>
      <div className="space-y-1.5">
        {chatUsers.map((user) => (
          <div key={user.agent_id} className="flex items-center justify-between gap-3 text-theme-sm">
            <span className="flex items-center gap-2 text-gray-700 dark:text-obsidian-on-surface-variant">
              {user.name}
              {user.role === "leader" && (
                <Badge size="sm" color="primary">
                  Leader
                </Badge>
              )}
            </span>
            <span className="text-gray-500 dark:text-obsidian-outline">
              Chat {user.used.toLocaleString()} · Role-play {(roleplayByAgent.get(user.agent_id) ?? 0).toLocaleString()}
            </span>
          </div>
        ))}
      </div>
    </div>
  );
}

function CostBreakdown({
  detail,
  isLoading,
  error,
}: {
  detail: UsageAnalyticsDetail | undefined;
  isLoading: boolean;
  error: string | null;
}) {
  if (isLoading) {
    return <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">Loading breakdown…</p>;
  }
  if (error) {
    return <p className="text-theme-sm text-error-600 dark:text-error-400">{error}</p>;
  }
  if (!detail) {
    return null;
  }
  const costBreakdown = detail.cost_breakdown ?? [];

  if (costBreakdown.length === 0) {
    return <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">No LLM activity in this range.</p>;
  }

  const totalCost = costBreakdown.reduce((sum, row) => sum + row.estimated_cost_usd, 0);

  return (
    <div className="space-y-2">
      {costBreakdown
        .slice()
        .sort((a, b) => b.estimated_cost_usd - a.estimated_cost_usd)
        .map((row) => (
          <div key={row.purpose} className="flex items-center justify-between gap-3 border-b border-gray-100 pb-2 text-theme-sm last:border-0 dark:border-obsidian-outline-variant">
            <span className="text-gray-700 dark:text-obsidian-on-surface-variant">{PURPOSE_LABELS[row.purpose] ?? row.purpose}</span>
            <span className="text-right text-gray-500 dark:text-obsidian-outline">
              {row.audio_seconds > 0
                ? `${row.audio_seconds.toLocaleString()}s audio`
                : `${(row.prompt_tokens + row.completion_tokens).toLocaleString()} tokens`}
              {" · "}
              <span className="font-medium text-gray-800 dark:text-obsidian-on-surface">{formatUsd(row.estimated_cost_usd)}</span>
            </span>
          </div>
        ))}
      <div className="flex items-center justify-between pt-1 text-theme-sm font-medium text-gray-800 dark:text-obsidian-on-surface">
        <span>Total</span>
        <span>{formatUsd(totalCost)}</span>
      </div>
    </div>
  );
}
