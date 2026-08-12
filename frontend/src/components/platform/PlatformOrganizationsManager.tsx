"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
import DataTableContainer from "@/components/common/DataTableContainer";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import Select from "@/components/form/Select";
import { PlusIcon } from "@/icons";
import {
  ApiError,
  CreatePlatformOrganizationInput,
  PlatformOrganization,
  createPlatformOrganization,
  listPlatformOrganizations,
} from "@/lib/api";

const emptyForm: CreatePlatformOrganizationInput = {
  name: "",
  code: "",
  leader_name: "",
  leader_email: "",
  trial_duration_days: 14,
};

const TIER_LABELS: Record<string, string> = { "1": "Tier 1", "2": "Tier 2", "3": "Tier 3", custom: "Unlimited" };

export default function PlatformOrganizationsManager() {
  const [organizations, setOrganizations] = useState<PlatformOrganization[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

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

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      setOrganizations(await listPlatformOrganizations());
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load organizations.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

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
      await refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to create organization.");
    } finally {
      setIsSaving(false);
    }
  }

  const canSubmit =
    form.name.trim() && form.code.trim() && form.leader_name.trim() && form.leader_email.trim();

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-end">
        <Button size="sm" startIcon={<PlusIcon />} onClick={openCreateModal}>
          New Organization
        </Button>
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      <div className="hidden md:block">
        <DataTableContainer>
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-obsidian-outline-variant">
              <TableRow>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Name
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Tier
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Subscription
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-obsidian-on-surface-variant">
                  {""}
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {isLoading && <TableSkeletonRows columns={5} />}
              {!isLoading && organizations.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    No organizations yet — create the first one.
                  </TableCell>
                </TableRow>
              )}
              {organizations.map((org) => (
                <TableRow key={org.id}>
                  <TableCell className="px-5 py-4 text-start">
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{org.name}</span>
                    <span className="block text-theme-xs text-gray-400 dark:text-obsidian-outline">{org.code}</span>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
                    {TIER_LABELS[org.tier] ?? org.tier}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <SubscriptionBadge status={org.subscription_status} />
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={org.status === "active" ? "success" : "light"}>
                      {org.status === "active" ? "Active" : "Suspended"}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Link href={`/platform/organizations/${org.id}`} className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline">
                      View
                    </Link>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </DataTableContainer>
      </div>

      {/* Mobile: stacked cards (default pattern, see MASTER.md §11). */}
      <div className="space-y-3 md:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-20 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && organizations.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            No organizations yet — create the first one.
          </p>
        )}
        {organizations.map((org) => (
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
              <Badge size="sm" color={org.status === "active" ? "success" : "light"}>
                {org.status === "active" ? "Active" : "Suspended"}
              </Badge>
            </div>
            <div className="mt-3 flex items-center gap-3 text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
              <span>{TIER_LABELS[org.tier] ?? org.tier}</span>
              <SubscriptionBadge status={org.subscription_status} />
            </div>
          </Link>
        ))}
      </div>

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
