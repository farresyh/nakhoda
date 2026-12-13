"use client";

import React, { useState } from "react";
import Link from "next/link";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import Badge from "@/components/ui/badge/Badge";
import BillingCoverageBadge from "./BillingCoverageBadge";
import { DirectoryControls, DirectoryPagination } from "./PlatformOrganizationDirectoryControls";
import { useOrganizationDirectory } from "./useOrganizationDirectory";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import RadioSm from "@/components/form/input/RadioSm";
import Select from "@/components/form/Select";
import { PlusIcon } from "@/icons";
import {
  ApiError,
  CreatePlatformOrganizationInput,
  PlatformOrganization,
  createPlatformOrganization,
} from "@/lib/api";

const emptyForm: CreatePlatformOrganizationInput = {
  name: "",
  code: "",
  leader_name: "",
  leader_email: "",
  billing_mode: "trial",
  trial_duration_days: 14,
};

const TIER_LABELS: Record<string, string> = { "1": "Tier 1", "2": "Tier 2", "3": "Tier 3", custom: "Unlimited" };

export default function PlatformOrganizationsManager() {
  const { query, result, facets, loading: isLoading, error: listError, changeCriteria, changePage, refresh } = useOrganizationDirectory();
  const displayedOrganizations = result?.organizations ?? [];

  const { isOpen, openModal, closeModal } = useModal();
  const [form, setForm] = useState<CreatePlatformOrganizationInput>(emptyForm);
  const [formError, setFormError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);

  // docs/adr.md ADR-044 #12/#13 — returned once in the create response,
  // same "own confirmation modal so it isn't lost" pattern as
  // TeamManager.tsx's Add-Agent flow.
  const [createdCredential, setCreatedCredential] = useState<{
    orgName: string;
    email: string;
    password: string;
  } | null>(null);

  function openCreateModal() {
    setForm(emptyForm);
    setFormError(null);
    openModal();
  }

  async function handleSubmit() {
    setFormError(null);
    setIsSaving(true);
    try {
      const result = await createPlatformOrganization(form);
      closeModal();
      setCreatedCredential({
        orgName: result.organization.name,
        email: result.leader.email,
        password: result.temporary_password,
      });
      refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to create organization.");
    } finally {
      setIsSaving(false);
    }
  }

  const emptyMessage = listError
    ? "The organization list could not be loaded."
    : (result?.directory.total ?? 0) > 0
      ? "This page no longer has organizations. Go back to the previous page."
      : query.coverage !== "all" && (result?.directory.search_total ?? 0) > 0
        ? "No organizations match this coverage filter."
        : query.search
          ? "No organizations match this search."
          : "No organizations yet. Create the first one.";

  const paid = form.billing_mode === "paid";
  const canSubmit =
    form.name.trim() &&
    form.code.trim() &&
    form.leader_name.trim() &&
    form.leader_email.trim() &&
    (paid ? !!form.period_start && !!form.period_end && !!form.tier_at_payment : !!form.trial_duration_days);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-end gap-2">
        <Link
          href="/platform/organizations/expiry-preview"
          className="inline-flex min-h-11 items-center rounded-md px-3 text-theme-sm font-medium text-brand-800 hover:underline focus-visible:outline-2 focus-visible:outline-brand-800 dark:text-brand-400 dark:focus-visible:outline-brand-400"
        >
          Preview paid expiry
        </Link>
        <Button size="sm" startIcon={<PlusIcon />} onClick={openCreateModal}>
          New Organization
        </Button>
      </div>

      <DirectoryControls query={query} facets={facets} onChange={changeCriteria} />

      {listError && (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          <p role="alert">{listError}</p>
          <Button size="sm" variant="outline" onClick={refresh}>Retry</Button>
        </div>
      )}

      {/* ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          {isLoading ? (
            <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {Array.from({ length: 4 }).map((_, i) => (
                <div key={i} className="flex gap-5 px-5 py-4">
                  {Array.from({ length: 5 }).map((__, j) => (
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
              value={displayedOrganizations}
              lazy
              sortField={query.sort}
              sortOrder={query.direction === "asc" ? 1 : -1}
              onSort={(event) => {
                const field = event.sortField;
                if (field === "name" || field === "tier" || field === "subscription_status" || field === "status") {
                  changeCriteria({ sort: field, direction: event.sortOrder === -1 ? "desc" : "asc" });
                }
              }}
              emptyMessage={
                <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  {emptyMessage}
                </div>
              }
            >
              <Column
                field="name"
                header="Name"
                sortable
                headerClassName={STICKY_FIRST_COL_CLASS}
                bodyClassName={STICKY_FIRST_COL_CLASS}
                body={(org) => (
                  <div>
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                      {org.name}
                    </span>
                    <span className="block text-theme-xs text-gray-400 dark:text-obsidian-outline">
                      {org.code}
                    </span>
                  </div>
                )}
              />
              <Column
                field="tier"
                header="Tier"
                sortable
                body={(org) => <span className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">{TIER_LABELS[org.tier] ?? org.tier}</span>}
              />
              <Column
                field="subscription_status"
                header="Recorded subscription"
                sortable
                body={(org) => <SubscriptionBadge status={org.subscription_status} />}
              />
              <Column
                field="billing_coverage.status"
                header="Payment coverage"
                body={(org) => <BillingCoverageBadge coverage={org.billing_coverage} />}
              />
              <Column
                field="status"
                header="Access"
                sortable
                body={(org) => (
                  <Badge size="sm" color={org.status === "active" ? "success" : "light"}>
                    {org.status === "active" ? "Active" : "Suspended"}
                  </Badge>
                )}
              />
              <Column
                header=""
                headerClassName={STICKY_LAST_COL_CLASS}
                bodyClassName={STICKY_LAST_COL_CLASS}
                body={(org) => (
                  <Link href={`/platform/organizations/${org.id}`} className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
                    View
                  </Link>
                )}
              />
            </DataTable>
          )}
        </DataTableContainer>
      </div>

      {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
      <div className="space-y-3 lg:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-20 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && displayedOrganizations.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            {emptyMessage}
          </p>
        )}
        {!isLoading && displayedOrganizations.map((org) => (
          <Link
            key={org.id}
            href={`/platform/organizations/${org.id}`}
            className="block rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <span className="block truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{org.name}</span>
                <span className="block text-theme-xs text-gray-400 dark:text-obsidian-outline">{org.code}</span>
              </div>
              <div className="shrink-0 text-right">
                <p className="mb-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">Access</p>
                <Badge size="sm" color={org.status === "active" ? "success" : "light"}>
                  {org.status === "active" ? "Active" : "Suspended"}
                </Badge>
              </div>
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-2 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              <span>{TIER_LABELS[org.tier] ?? org.tier}</span>
              <span>Recorded subscription:</span>
              <SubscriptionBadge status={org.subscription_status} />
            </div>
            <div className="mt-3 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
              <p className="mb-1 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">Payment coverage</p>
              <BillingCoverageBadge coverage={org.billing_coverage} />
            </div>
          </Link>
        ))}
      </div>

      <DirectoryPagination result={result} loading={isLoading} onPage={changePage} />

      <Modal isOpen={isOpen} onClose={closeModal} size="md" className="p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">New Organization</h4>
        <div className="space-y-5">
          {formError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {formError}
            </div>
          )}
          <div>
            <Label htmlFor="org-name">
              Organization name <span className="text-error-500">*</span>
            </Label>
            <Input id="org-name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
          </div>
          <div>
            <Label htmlFor="org-code">
              Code <span className="text-error-500">*</span>
            </Label>
            <Input
              id="org-code"
              placeholder="e.g. jw-agency"
              value={form.code}
              onChange={(e) => setForm({ ...form, code: e.target.value })}
            />
          </div>
          <div>
            <Label htmlFor="org-leader-name">
              Leader name <span className="text-error-500">*</span>
            </Label>
            <Input
              id="org-leader-name"
              value={form.leader_name}
              onChange={(e) => setForm({ ...form, leader_name: e.target.value })}
            />
          </div>
          <div>
            <Label htmlFor="org-leader-email">
              Leader email <span className="text-error-500">*</span>
            </Label>
            <Input
              id="org-leader-email"
              type="email"
              value={form.leader_email}
              onChange={(e) => setForm({ ...form, leader_email: e.target.value })}
            />
          </div>
          {/* docs/adr.md ADR-065 #10 — Trial vs "Bayar Terus", discriminated
              by billing_mode. Trial is the legacy 7/14-day path; paid
              provisions the org active with a tier + payment record in one
              action. Receipt is uploaded later from the org detail page
              (ADR-065 #11) — a presigned upload needs the org ID, which only
              exists after creation. */}
          <div>
            <Label>Billing</Label>
            <div className="mt-2 flex items-center gap-6">
              <RadioSm
                id="billing-trial"
                name="billing_mode"
                value="trial"
                checked={form.billing_mode === "trial"}
                onChange={() => setForm({ ...form, billing_mode: "trial" })}
                label="Trial (7 / 14 days)"
              />
              <RadioSm
                id="billing-paid"
                name="billing_mode"
                value="paid"
                checked={form.billing_mode === "paid"}
                onChange={() => setForm({ ...form, billing_mode: "paid" })}
                label="Bayar Terus"
              />
            </div>
          </div>

          {!paid && (
            <div>
              <Label htmlFor="org-trial-duration">Trial length</Label>
              <Select
                options={[
                  { value: "7", label: "7 days" },
                  { value: "14", label: "14 days" },
                ]}
                defaultValue={String(form.trial_duration_days)}
                onChange={(value) => setForm({ ...form, trial_duration_days: value === "7" ? 7 : 14 })}
              />
            </div>
          )}

          {paid && (
            <>
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <Label htmlFor="paid-period-start">
                    Period start <span className="text-error-500">*</span>
                  </Label>
                  <Input
                    id="paid-period-start"
                    type="date"
                    value={form.period_start ?? ""}
                    onChange={(e) => setForm({ ...form, period_start: e.target.value })}
                  />
                </div>
                <div>
                  <Label htmlFor="paid-period-end">
                    Period end <span className="text-error-500">*</span>
                  </Label>
                  <Input
                    id="paid-period-end"
                    type="date"
                    value={form.period_end ?? ""}
                    onChange={(e) => setForm({ ...form, period_end: e.target.value })}
                  />
                </div>
              </div>
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <Label htmlFor="paid-tier">Tier</Label>
                  <Select
                    options={[
                      { value: "1", label: "Tier 1" },
                      { value: "2", label: "Tier 2" },
                      { value: "3", label: "Tier 3" },
                      { value: "custom", label: "Unlimited" },
                    ]}
                    defaultValue={form.tier_at_payment ?? ""}
                    onChange={(value) =>
                      setForm({ ...form, tier_at_payment: value as CreatePlatformOrganizationInput["tier_at_payment"] })
                    }
                  />
                </div>
                <div>
                  <Label htmlFor="paid-amount">Amount (RM, optional)</Label>
                  <Input
                    id="paid-amount"
                    type="number"
                    value={form.amount ?? ""}
                    onChange={(e) => setForm({ ...form, amount: e.target.value ? Number(e.target.value) : null })}
                  />
                </div>
              </div>
            </>
          )}
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={closeModal}>
              Cancel
            </Button>
            <Button size="sm" onClick={handleSubmit} disabled={isSaving || !canSubmit}>
              {isSaving ? "Creating..." : "Create"}
            </Button>
          </div>
        </div>
      </Modal>

      <Modal isOpen={createdCredential !== null} onClose={() => setCreatedCredential(null)} size="md" className="p-6">
        <h4 className="mb-3 text-lg font-medium text-gray-800 dark:text-white/90">
          {createdCredential?.orgName} Created
        </h4>
        <p className="mb-4 text-sm text-gray-500 dark:text-gray-400">
          Share this temporary password with {createdCredential?.email} — it will not be shown again.
        </p>
        <div className="mb-5 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 font-mono text-sm text-gray-800 dark:border-white/[0.05] dark:bg-white/[0.03] dark:text-white/90">
          {createdCredential?.password}
        </div>
        <div className="flex justify-end">
          <Button size="sm" onClick={() => setCreatedCredential(null)}>
            Done
          </Button>
        </div>
      </Modal>
    </div>
  );
}

export function SubscriptionBadge({ status }: { status: PlatformOrganization["subscription_status"] }) {
  const color = { trial: "warning", active: "success", overdue: "error", cancelled: "light" } as const;
  const label = { trial: "Trial", active: "Active", overdue: "Overdue", cancelled: "Cancelled" } as const;
  return (
    <Badge size="sm" color={color[status]}>
      {label[status]}
    </Badge>
  );
}
